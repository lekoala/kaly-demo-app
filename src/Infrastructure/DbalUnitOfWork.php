<?php

declare(strict_types=1);

namespace App\Infrastructure;

use Doctrine\DBAL\Connection;

final readonly class DbalUnitOfWork implements UnitOfWork
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    #[\Override]
    public function transactionally(callable $operation): mixed
    {
        return $this->connection->transactional(static fn(): mixed => $operation());
    }
}
