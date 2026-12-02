<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Typed decoding for the API tests.
 *
 * kaly-tests assertions accept mixed values, but static analysis should not
 * have to guess that a JSON document is an array before it is indexed.
 */
final class ApiJson
{
    /**
     * @return array<string,mixed>
     */
    public static function body(ResponseInterface $response): array
    {
        $decoded = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new RuntimeException('The response body is not a JSON object');
        }

        /** @var array<string,mixed> $decoded */
        return $decoded;
    }

    /**
     * @param array<string,mixed> $problem
     * @return array<string,string> Field name to stable error code.
     */
    public static function errorCodes(array $problem): array
    {
        $errors = $problem['errors'] ?? null;
        if (!is_array($errors)) {
            throw new RuntimeException('The problem document has no errors list');
        }

        $codes = [];
        foreach ($errors as $error) {
            if (!is_array($error)) {
                throw new RuntimeException('A problem error is not an object');
            }
            $field = $error['field'] ?? null;
            $code = $error['code'] ?? null;
            if (!is_string($field) || !is_string($code)) {
                throw new RuntimeException('A problem error has no field and code');
            }
            $codes[$field] = $code;
        }

        return $codes;
    }
}
