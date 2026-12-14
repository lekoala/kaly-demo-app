<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Buggregator\Trap\Client\Profiler\Clock;
use Buggregator\Trap\Client\Profiler\Excimer;
use Buggregator\Trap\Client\Profiler\Format;

use function trap;

/**
 * Sends Excimer samples to Buggregator, converted to the XHProf payload its
 * profiler module expects.
 */
final readonly class TrapProfiler implements Profiler
{
    public function __construct(
        /** @var non-empty-string */
        private string $endpoint,
        private float $sampleRate = 0.1,
        private string $clock = 'wall',
        private string $project = '',
    ) {}

    /**
     * @param non-empty-string $name
     * @param array<non-empty-string, string> $tags
     */
    #[\Override]
    public function profile(string $name, array $tags, callable $callback): mixed
    {
        $clock = $this->clock === 'cpu' ? Clock::Cpu : Clock::Wall;

        return trap()::profile(new Excimer(period: 0.001, clock: $clock))
            ->name($name)
            ->tags($tags)
            ->sample($this->sampleRate)
            ->toServer(
                $this->endpoint,
                Format::XHProf,
                $this->project !== '' ? ['X-Buggregator-Project' => $this->project] : [],
            )
            ->run($callback);
    }
}
