<?php

declare(strict_types=1);

namespace Api;

use Kaly\View\View;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use RuntimeException;

/**
 * The contract and its human-readable companion.
 *
 * The OpenAPI document is the source of truth; the HTML page is a static
 * reading of it, without JavaScript. Factories are constructor dependencies:
 * an action parameter is a route value or the trailing RequestInput, never a
 * service.
 */
final readonly class OpenApiController
{
    public function __construct(
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
    ) {}

    public function spec(): ResponseInterface
    {
        $path = dirname(__DIR__) . '/openapi.yaml';
        $yaml = file_get_contents($path);
        if (!is_string($yaml)) {
            throw new RuntimeException("Cannot read the OpenAPI contract at {$path}");
        }

        return $this->responses
            ->createResponse(200)
            ->withHeader('Content-Type', 'application/yaml; charset=utf-8')
            ->withHeader('Cache-Control', 'public, max-age=300')
            ->withBody($this->streams->createStream($yaml));
    }

    public function docs(): View
    {
        return View::of('@api/docs');
    }
}
