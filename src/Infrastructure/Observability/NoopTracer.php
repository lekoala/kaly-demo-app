<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

final readonly class NoopTracer implements Tracer
{
    #[\Override]
    public function span(string $op, string $description, array $attributes, callable $callback): mixed
    {
        return $callback();
    }

    #[\Override]
    public function transaction(string $name, array $attributes, callable $callback): mixed
    {
        return $callback();
    }

    #[\Override]
    public function continue(
        string $name,
        array $attributes,
        ?string $sentryTrace,
        ?string $baggage,
        callable $callback,
    ): mixed {
        return $callback();
    }

    #[\Override]
    public function traceId(): ?string
    {
        return null;
    }

    #[\Override]
    public function traceparent(): ?string
    {
        return null;
    }

    #[\Override]
    public function baggage(): ?string
    {
        return null;
    }
}
