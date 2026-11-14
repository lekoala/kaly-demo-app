<?php

declare(strict_types=1);

namespace Docs\Contact;

interface ContactMessageRepository
{
    public function add(ContactMessage $message): void;

    public function count(): int;
}
