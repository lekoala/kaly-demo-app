<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

final readonly class NoopTracer implements Tracer
{
    public function span(string $op, string $description, array $attributes, callable $callback): mixed
    {
        return $callback();
    }

    public function transaction(string $name, array $attributes, callable $callback): mixed
    {
        return $callback();
    }

    public function continue(
        string $name,
        array $attributes,
        ?string $sentryTrace,
        ?string $baggage,
        callable $callback,
    ): mixed {
        return $callback();
    }

    public function traceId(): ?string
    {
        return null;
    }

    public function traceparent(): ?string
    {
        return null;
    }

    public function baggage(): ?string
    {
        return null;
    }
}
