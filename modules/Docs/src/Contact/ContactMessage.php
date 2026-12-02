<?php

declare(strict_types=1);

namespace Docs\Contact;

use DateTimeImmutable;

final readonly class ContactMessage
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public string $message,
        public ?string $phone,
        public DateTimeImmutable $createdAt,
    ) {}
}
