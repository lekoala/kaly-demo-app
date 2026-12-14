<?php

declare(strict_types=1);

namespace Docs\Contact;

use Kaly\Mago\Attribute\RestrictedTo;

interface ContactMessageRepository
{
    #[RestrictedTo(SubmitContactMessage::class)]
    public function add(ContactMessage $message): void;

    public function count(): int;
}
