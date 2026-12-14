<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Adds the active Sentry trace id to every log record. Buggregator links a
 * Monolog record to its trace through `extra.trace_id`.
 */
final readonly class TraceIdProcessor implements ProcessorInterface
{
    public function __construct(
        private Tracer $tracer,
    ) {}

    #[\Override]
    public function __invoke(LogRecord $record): LogRecord
    {
        $traceId = $this->tracer->traceId();
        if ($traceId === null) {
            return $record;
        }

        $record->extra['trace_id'] = $traceId;

        return $record;
    }
}
