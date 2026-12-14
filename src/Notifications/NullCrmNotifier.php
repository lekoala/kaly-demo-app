<?php

declare(strict_types=1);

namespace App\Notifications;

use Psr\Log\LoggerInterface;

final readonly class NullCrmNotifier implements CrmNotifier
{
    public function __construct(
        private LoggerInterface $logger,
    ) {}

    #[\Override]
    public function notify(string $correlationId, string $email, ?string $phone): CrmResult
    {
        $this->logger->info('CRM notification disabled, event not sent', ['correlation_id' => $correlationId]);

        return CrmResult::Accepted;
    }
}
