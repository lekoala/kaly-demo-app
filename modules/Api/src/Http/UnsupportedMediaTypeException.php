<?php

declare(strict_types=1);

namespace Api\Http;

use Kaly\Http\Exception\HttpException;

/**
 * The operation does not accept the request media type.
 *
 * Kaly has no 415 exception of its own because the accepted representation is
 * an application decision. The body stays empty so a JSON client receives a
 * Problem Details document, exactly like the other API failures.
 */
final class UnsupportedMediaTypeException extends HttpException
{
    public function __construct(string $message = 'Unsupported media type')
    {
        parent::__construct($message, 415);
    }

    public function getResponseBody(): string
    {
        return '';
    }
}
