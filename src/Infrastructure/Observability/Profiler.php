<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

/**
 * Profiles one unit of work. The no-op implementation runs the callback; the
 * Trap implementation converts an Excimer sample stream to the XHProf format
 * expected by Buggregator.
 */
interface Profiler
{
    /**
     * @template T
     * @param non-empty-string $name
     * @param array<non-empty-string, string> $tags
     * @param callable(): T $callback
     * @return T
     */
    public function profile(string $name, array $tags, callable $callback): mixed;
}
