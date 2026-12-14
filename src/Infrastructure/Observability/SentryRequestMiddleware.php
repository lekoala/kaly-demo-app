<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Kaly\Core\HttpContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * One Sentry transaction per HTTP cycle.
 *
 * The request id is a Kaly concern, the trace id a telemetry concern: both are
 * attached to the transaction, but only the trace id is propagated.
 */
final readonly class SentryRequestMiddleware implements MiddlewareInterface
{
    public function __construct(
        private Tracer $tracer,
        private string $environment,
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $context = HttpContext::tryFrom($request);
        $attributes = ['environment' => $this->environment];
        if ($context !== null) {
            $attributes['request_id'] = $context->requestId();
        }

        return $this->tracer->transaction(
            $request->getMethod() . ' ' . $request->getUri()->getPath(),
            $attributes,
            static fn(): ResponseInterface => $handler->handle($request),
        );
    }
}
