<?php

declare(strict_types=1);

namespace App\Mail;

/**
 * The mail transport and sender identity, read from `MAILER_*`.
 *
 * Both values are configuration, not service behaviour: they are resolved
 * once at composition and injected as an object.
 */
final readonly class MailerConfig
{
    public function __construct(
        public string $dsn = 'null://default',
        public string $from = 'no-reply@example.test',
    ) {
    }
}
