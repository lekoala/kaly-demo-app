<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Kaly\Tests\Assertion\CheckFailure;
use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\RequestValidator;
use League\OpenAPIValidation\PSR7\ResponseValidator;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The OpenAPI contract, compiled once per kaly-tests worker.
 *
 * The validator is immutable and reusable, which is exactly what a worker
 * resource is for. A failed validation is a CheckFailure (a failed external
 * assertion); a broken validator stays an execution error.
 */
final readonly class ApiContract
{
    private function __construct(
        private RequestValidator $requests,
        private ResponseValidator $responses,
    ) {}

    public static function create(): self
    {
        $path = dirname(__DIR__, 2) . '/modules/Api/openapi.yaml';
        $builder = new ValidatorBuilder()->fromYamlFile($path);

        return new self($builder->getRequestValidator(), $builder->getResponseValidator());
    }

    public function assertResponse(string $operationPath, string $method, ResponseInterface $response): void
    {
        try {
            $this->responses->validate(new OperationAddress($operationPath, strtolower($method)), $response);
        } catch (ValidationFailed $failure) {
            throw new CheckFailure($failure->getMessage(), previous: $failure);
        }
    }

    public function assertRequest(ServerRequestInterface $request): void
    {
        try {
            $this->requests->validate($request);
        } catch (ValidationFailed $failure) {
            throw new CheckFailure($failure->getMessage(), previous: $failure);
        }
    }
}
