<?php

declare(strict_types=1);

namespace Api\Http;

use Kaly\Http\Exception\BadRequestException;
use Kaly\Http\Exception\UnsupportedMediaTypeException;
use Kaly\Http\MediaType;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The representation policy of the v1 write operations.
 *
 * It runs after routing on purpose: a POST on a GET-only route is a 405, not a
 * 415, and an unknown URL is a 404, not a complaint about its body. The generic
 * Kaly JsonBodyParser handles the decoding; this middleware only decides which
 * requests the API is willing to decode.
 *
 * v1 writes are JSON only, and their complete input is the body. Kaly's
 * InputMapper merges the query string and the body by design, which is useful
 * for HTML forms but would let a client put required fields in the URL of a
 * JSON operation. The query string is therefore refused here, so the OpenAPI
 * request body remains the single source of truth.
 */
final readonly class ApiRequestPolicy implements MiddlewareInterface
{
    /**
     * @var list<string>
     */
    private const array WRITE_METHODS = ['POST', 'PUT', 'PATCH'];

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$this->owns($request)) {
            return $handler->handle($request);
        }

        if ($request->getQueryParams() !== []) {
            throw new BadRequestException('API writes accept their input in the JSON body, not in the query string');
        }

        $mediaType = MediaType::parse($request->getHeaderLine('Content-Type'));
        if (
            $mediaType === null
            || $mediaType->type !== 'application'
            || $mediaType->subtype !== 'json' && !str_ends_with($mediaType->subtype, '+json')
        ) {
            throw new UnsupportedMediaTypeException('API writes accept application/json');
        }

        return $handler->handle($request);
    }

    private function owns(ServerRequestInterface $request): bool
    {
        return (
            str_starts_with($request->getUri()->getPath(), '/api/v1/')
            && in_array(strtoupper($request->getMethod()), self::WRITE_METHODS, true)
        );
    }
}
