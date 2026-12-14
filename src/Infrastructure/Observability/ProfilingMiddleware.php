<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Kaly\Core\HttpContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Profiles one HTTP cycle with Excimer and sends the converted XHProf profile
 * to Buggregator. The no-op profiler makes this middleware free when
 * PROFILER_ENDPOINT is unset.
 */
final readonly class ProfilingMiddleware implements MiddlewareInterface
{
    public function __construct(
        private Profiler $profiler,
        private Tracer $tracer,
        private string $environment,
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $tags = ['environment' => $this->environment];
        $traceId = $this->tracer->traceId();
        if ($traceId !== null) {
            $tags['trace_id'] = $traceId;
        }

        $context = HttpContext::tryFrom($request);
        if ($context !== null) {
            $tags['request_id'] = $context->requestId();
        }

        return $this->profiler->profile(
            $request->getMethod() . ' ' . $request->getUri()->getPath(),
            $tags,
            static fn(): ResponseInterface => $handler->handle($request),
        );
    }
}
