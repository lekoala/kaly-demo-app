<?php

declare(strict_types=1);

namespace App\Infrastructure;

/**
 * The atomic boundary of the application, independent of DBAL.
 */
interface UnitOfWork
{
    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function transactionally(callable $operation): mixed;
}
