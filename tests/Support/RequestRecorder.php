<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The last request that reached the routed band.
 *
 * Kaly's TestClient returns the response only. A routed recorder is enough to
 * inspect the real request (headers, body, parsed body) without changing the
 * client or the application.
 */
final class RequestRecorder implements MiddlewareInterface
{
    public ?ServerRequestInterface $last = null;

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->last = $request;

        return $handler->handle($request);
    }
}
