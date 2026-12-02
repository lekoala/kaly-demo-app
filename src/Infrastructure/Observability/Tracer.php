<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

/**
 * The application-owned tracing port. Infrastructure adapters (Sentry, a
 * no-op in tests) implement it; domain and module code never sees the SDK.
 */
interface Tracer
{
    /**
     * @template T
     * @param array<string, scalar|null> $attributes
     * @param callable(): T $callback
     * @return T
     */
    public function span(string $op, string $description, array $attributes, callable $callback): mixed;

    /**
     * @template T
     * @param array<string, scalar|null> $attributes
     * @param callable(): T $callback
     * @return T
     */
    public function transaction(string $name, array $attributes, callable $callback): mixed;

    /**
     * Continue a trace propagated by another process, or start a new one.
     *
     * @template T
     * @param array<string, scalar|null> $attributes
     * @param callable(): T $callback
     * @return T
     */
    public function continue(
        string $name,
        array $attributes,
        ?string $sentryTrace,
        ?string $baggage,
        callable $callback,
    ): mixed;

    public function traceId(): ?string;

    /**
     * The `sentry-trace` header value for an outgoing HTTP request or a task.
     */
    public function traceparent(): ?string;

    /**
     * The `baggage` header value paired with the traceparent.
     */
    public function baggage(): ?string;
}
