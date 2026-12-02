<?php

declare(strict_types=1);

namespace App\Notifications;

/**
 * The CRM webhook endpoint. An empty endpoint disables the notification.
 */
final readonly class CrmConfig
{
    public function __construct(
        public string $endpoint = '',
        public string $project = '',
    ) {}

    public function enabled(): bool
    {
        return $this->endpoint !== '';
    }
}
