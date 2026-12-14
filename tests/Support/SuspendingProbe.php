<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Fiber;
use Kaly\Core\HttpContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Suspends each request in the routed band, recording its HttpContext before
 * and after the interleave.
 */
final class SuspendingProbe implements MiddlewareInterface
{
    /**
     * @var array<string,int>
     */
    public array $before = [];

    /**
     * @var array<string,int>
     */
    public array $after = [];

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $label = $request->getHeaderLine('X-Probe');
        if ($label === '') {
            return $handler->handle($request);
        }

        $context = HttpContext::from($request);
        $this->before[$label] = spl_object_id($context);

        Fiber::suspend();

        $this->after[$label] = spl_object_id(HttpContext::from($request));

        return $handler->handle($request);
    }
}
