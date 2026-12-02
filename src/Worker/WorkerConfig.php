<?php

declare(strict_types=1);

namespace App\Worker;

use Kaly\Tasks\WorkerOptions;

/**
 * The worker's scalar configuration, read from `WORKER_*`.
 *
 * Units are part of the variable name: `WORKER_LEASE_SECONDS` is explicit
 * where `WORKER_LEASE` left the reader guessing. The queue list is an array,
 * which `EnvParameters` deliberately ignores, so the composition root maps it
 * explicitly from `WORKER_QUEUES`.
 */
final readonly class WorkerConfig
{
    /**
     * @param list<string> $queues
     */
    public function __construct(
        public array $queues = ['contact'],
        public int $leaseSeconds = 300,
        public int $taskTimeoutSeconds = 240,
        public int $idleSleepMs = 1000,
        public bool $stopWhenEmpty = false,
    ) {
    }

    public function options(): WorkerOptions
    {
        return new WorkerOptions(
            queues: $this->queues,
            lease: $this->leaseSeconds,
            timeout: $this->taskTimeoutSeconds,
            sleepMs: $this->idleSleepMs,
            stopWhenEmpty: $this->stopWhenEmpty,
        );
    }
}
