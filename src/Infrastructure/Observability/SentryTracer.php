<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Sentry\SentrySdk;
use Sentry\Tracing\Span;
use Sentry\Tracing\SpanContext;
use Sentry\Tracing\TransactionContext;

use function Sentry\continueTrace;
use function Sentry\startTransaction;
use function Sentry\trace;

/**
 * Sentry implementation of the tracing port.
 *
 * The SDK is initialized once by the composition root. This class only wraps
 * the current hub; it never configures a DSN or a transport.
 */
final readonly class SentryTracer implements Tracer
{
    #[\Override]
    public function span(string $op, string $description, array $attributes, callable $callback): mixed
    {
        $context = SpanContext::make()->setOp($op)->setDescription($description)->setData($attributes);

        return trace(static fn(): mixed => $callback(), $context);
    }

    #[\Override]
    public function transaction(string $name, array $attributes, callable $callback): mixed
    {
        $context = TransactionContext::make()->setName($name)->setOp('http.server')->setData($attributes);

        return $this->runTransaction($context, $callback);
    }

    #[\Override]
    public function continue(
        string $name,
        array $attributes,
        ?string $sentryTrace,
        ?string $baggage,
        callable $callback,
    ): mixed {
        $context =
            $sentryTrace !== null && $sentryTrace !== ''
                ? continueTrace($sentryTrace, $baggage ?? '')
                : TransactionContext::make();

        $context->setName($name)->setOp('task')->setData($attributes);

        return $this->runTransaction($context, $callback);
    }

    #[\Override]
    public function traceId(): ?string
    {
        return $this->currentSpan()?->getTraceId()->__toString();
    }

    #[\Override]
    public function traceparent(): ?string
    {
        return $this->currentSpan()?->toTraceparent();
    }

    #[\Override]
    public function baggage(): ?string
    {
        return $this->currentSpan()?->toBaggage();
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function runTransaction(TransactionContext $context, callable $callback): mixed
    {
        $hub = SentrySdk::getCurrentHub();
        $parent = $hub->getSpan();
        $transaction = startTransaction($context);
        $hub->setSpan($transaction);

        try {
            return $callback();
        } finally {
            $transaction->finish();
            $hub->setSpan($parent);
        }
    }

    private function currentSpan(): ?Span
    {
        return SentrySdk::getCurrentHub()->getSpan();
    }
}
