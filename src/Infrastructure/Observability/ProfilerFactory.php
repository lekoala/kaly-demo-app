<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Buggregator\Trap\Client\Profiler\Excimer;
use LogicException;

final class ProfilerFactory
{
    public static function create(string $endpoint, float $sampleRate, string $clock, string $project = ''): Profiler
    {
        if ($endpoint === '') {
            return new NoopProfiler();
        }

        if (!extension_loaded('excimer')) {
            throw new LogicException('PROFILER_ENDPOINT is set but ext-excimer is not installed.');
        }

        if (!class_exists(Excimer::class) || !function_exists('trap')) {
            throw new LogicException(
                'PROFILER_ENDPOINT is set but buggregator/trap is not installed. Run composer install with dev dependencies.',
            );
        }

        return new TrapProfiler($endpoint, $sampleRate, $clock, $project);
    }
}
