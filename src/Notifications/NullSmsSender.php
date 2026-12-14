<?php

declare(strict_types=1);

namespace App\Notifications;

use Psr\Log\LoggerInterface;

final readonly class NullSmsSender implements SmsSender
{
    public function __construct(
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws void
     */
    #[\Override]
    public function send(string $to, string $body, string $correlationId): void
    {
        $this->logger->info('SMS disabled, message not sent', ['correlation_id' => $correlationId]);
    }
}
