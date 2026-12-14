<?php

declare(strict_types=1);

namespace Docs\Contact;

use Doctrine\DBAL\Connection;

final readonly class DbalContactMessageRepository implements ContactMessageRepository
{
    public function __construct(
        private Connection $connection,
    ) {}

    #[\Override]
    public function add(ContactMessage $message): void
    {
        $this->connection->insert('contact_messages', [
            'id' => $message->id,
            'name' => $message->name,
            'email' => $message->email,
            'message' => $message->message,
            'phone' => $message->phone,
            'created_at' => $message->createdAt->format('Y-m-d H:i:s.uP'),
        ]);
    }

    #[\Override]
    public function count(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM contact_messages');
    }
}
