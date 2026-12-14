<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

final readonly class NoopProfiler implements Profiler
{
    #[\Override]
    public function profile(string $name, array $tags, callable $callback): mixed
    {
        return $callback();
    }
}
