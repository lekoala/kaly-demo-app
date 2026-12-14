<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Infrastructure\Observability\Tracer;

final class RecordingTracer implements Tracer
{
    /**
     * @var list<array{kind:string,name:string,attributes:array<string, scalar|null>}>
     */
    public array $spans = [];

    public ?string $traceId = null;

    public ?string $traceparent = null;

    public ?string $baggage = null;

    #[\Override]
    public function span(string $op, string $description, array $attributes, callable $callback): mixed
    {
        $this->spans[] = ['kind' => 'span', 'name' => $op, 'attributes' => $attributes];

        return $callback();
    }

    #[\Override]
    public function transaction(string $name, array $attributes, callable $callback): mixed
    {
        $this->spans[] = ['kind' => 'transaction', 'name' => $name, 'attributes' => $attributes];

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
        $this->spans[] = ['kind' => 'continue', 'name' => $name, 'attributes' => $attributes];

        return $callback();
    }

    #[\Override]
    public function traceId(): ?string
    {
        return $this->traceId;
    }

    #[\Override]
    public function traceparent(): ?string
    {
        return $this->traceparent;
    }

    #[\Override]
    public function baggage(): ?string
    {
        return $this->baggage;
    }
}
