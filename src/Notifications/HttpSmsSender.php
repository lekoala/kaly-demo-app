<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Infrastructure\Observability\Tracer;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;

/**
 * Sends a Twilio-shaped JSON payload through a PSR-18 client.
 *
 * Buggregator exposes exactly this shape on `/sms/twilio`, so development and
 * production use the same adapter with a different endpoint.
 */
final readonly class HttpSmsSender implements SmsSender
{
    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requests,
        private StreamFactoryInterface $streams,
        private SmsConfig $config,
        private Tracer $tracer,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws SmsDeliveryException
     */
    #[\Override]
    public function send(string $to, string $body, string $correlationId): void
    {
        $this->tracer->span('sms.send', 'SMS acknowledgement', ['correlation_id' => $correlationId], function () use (
            $to,
            $body,
            $correlationId,
        ): void {
            $payload = json_encode([
                'MessageSid' => 'SM' . $correlationId,
                'From' => $this->config->from,
                'To' => $to,
                'Body' => $body,
            ], JSON_THROW_ON_ERROR);

            $request = $this->requests
                ->createRequest('POST', $this->config->endpoint)
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streams->createStream($payload));

            $traceparent = $this->tracer->traceparent();
            if ($traceparent !== null) {
                $request = $request->withHeader('sentry-trace', $traceparent);
            }

            try {
                $response = $this->client->sendRequest($request);
            } catch (ClientExceptionInterface $exception) {
                $this->logger->warning('SMS transport failed', [
                    'correlation_id' => $correlationId,
                    'error' => $exception->getMessage(),
                ]);
                throw new SmsDeliveryException('SMS transport failed', 0, $exception);
            }

            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                $this->logger->warning('SMS gateway rejected the message', [
                    'correlation_id' => $correlationId,
                    'status' => $status,
                ]);
                throw new SmsDeliveryException("SMS gateway answered {$status}");
            }

            $this->logger->info('SMS acknowledgement sent', ['correlation_id' => $correlationId]);
        });
    }
}
