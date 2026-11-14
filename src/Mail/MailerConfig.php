<?php

declare(strict_types=1);

namespace App\Mail;

final readonly class MailerConfig
{
    public function __construct(
        public string $from,
    ) {
    }
}
