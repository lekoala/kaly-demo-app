<?php

declare(strict_types=1);

namespace Pages\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Pages\Page;
use Pages\PageRepository;

final readonly class DbalPageRepository implements PageRepository
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function findByPath(string $path): ?Page
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, path, title, body, updated_at FROM pages WHERE path = ?',
            [$path],
        );

        if ($row === false) {
            return null;
        }

        return new Page(
            id: (string) $row['id'],
            path: (string) $row['path'],
            title: (string) $row['title'],
            body: (string) $row['body'],
            updatedAt: new DateTimeImmutable((string) $row['updated_at']),
        );
    }
}
