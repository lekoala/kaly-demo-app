<?php

declare(strict_types=1);

namespace App\Notifications;

/**
 * SMS transport configuration. An empty endpoint disables SMS entirely.
 */
final readonly class SmsConfig
{
    public function __construct(
        public string $endpoint = '',
        public string $from = '+10000000000',
    ) {}

    public function enabled(): bool
    {
        return $this->endpoint !== '';
    }
}
