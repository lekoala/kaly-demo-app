<?php

declare(strict_types=1);

namespace Api\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Every API error is a Problem Details document.
 *
 * The framework follows the client's Accept header, and a missing header or a
 * bare wildcard expresses no preference. That default is right for a web site
 * and wrong for an API: a 404 under /api must not switch to plain text because
 * a client forgot a header.
 *
 * The middleware runs before routing and only rewrites the header; it must not
 * throw before delegating. The request reaches the next stage only through
 * `handle()`, which is where the runner rebinds the request on the context. A
 * parser that mutates the request and then throws belongs to the routed band.
 */
final readonly class ApiErrorPolicy implements MiddlewareInterface
{
    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$this->owns($request->getUri()->getPath())) {
            return $handler->handle($request);
        }

        return $handler->handle($request->withHeader('Accept', 'application/json'));
    }

    private function owns(string $path): bool
    {
        return $path === '/api' || str_starts_with($path, '/api/');
    }
}
