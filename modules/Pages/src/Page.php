<?php

declare(strict_types=1);

namespace Pages;

use DateTimeImmutable;

/**
 * A CMS page: the dynamic half of the routing.
 *
 * The path is stored without leading or trailing slash; the empty string is
 * the home page.
 */
final readonly class Page
{
    public function __construct(
        public string $id,
        public string $path,
        public string $title,
        public string $body,
        public DateTimeImmutable $updatedAt,
    ) {
    }
}
