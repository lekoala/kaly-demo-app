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
 * Posts an acknowledgement event to the application's CRM boundary.
 *
 * A 4xx is a business rejection, a 5xx or a transport error is retryable. The
 * adapter returns that distinction; only the task decides how to retry.
 */
final readonly class HttpCrmNotifier implements CrmNotifier
{
    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requests,
        private StreamFactoryInterface $streams,
        private CrmConfig $config,
        private Tracer $tracer,
        private LoggerInterface $logger,
    ) {}

    #[\Override]
    public function notify(string $correlationId, string $email, ?string $phone): CrmResult
    {
        return $this->tracer->span(
            'http.crm',
            'CRM acknowledgement',
            ['correlation_id' => $correlationId],
            function () use ($correlationId, $email, $phone): CrmResult {
                $payload = json_encode([
                    'event' => 'contact.acknowledged',
                    'correlation_id' => $correlationId,
                    'email' => $email,
                    'phone' => $phone,
                ], JSON_THROW_ON_ERROR);

                $request = $this->requests
                    ->createRequest('POST', $this->config->endpoint)
                    ->withHeader('Content-Type', 'application/json')
                    ->withHeader('Idempotency-Key', $correlationId)
                    ->withBody($this->streams->createStream($payload));

                if ($this->config->project !== '') {
                    $request = $request->withHeader('X-Buggregator-Project', $this->config->project);
                }

                $traceparent = $this->tracer->traceparent();
                if ($traceparent !== null) {
                    $request = $request->withHeader('sentry-trace', $traceparent);
                }

                try {
                    $response = $this->client->sendRequest($request);
                } catch (ClientExceptionInterface $exception) {
                    $this->logger->warning('CRM transport failed', [
                        'correlation_id' => $correlationId,
                        'error' => $exception->getMessage(),
                    ]);

                    return CrmResult::Retryable;
                }

                $status = $response->getStatusCode();
                if ($status >= 200 && $status < 300) {
                    $this->logger->info('CRM acknowledged the contact', ['correlation_id' => $correlationId]);

                    return CrmResult::Accepted;
                }

                if ($status >= 500 || in_array($status, [408, 425, 429], true)) {
                    $this->logger->warning('CRM is temporarily unavailable', [
                        'correlation_id' => $correlationId,
                        'status' => $status,
                    ]);

                    return CrmResult::Retryable;
                }

                $this->logger->error('CRM rejected the contact', [
                    'correlation_id' => $correlationId,
                    'status' => $status,
                ]);

                return CrmResult::Rejected;
            },
        );
    }
}
