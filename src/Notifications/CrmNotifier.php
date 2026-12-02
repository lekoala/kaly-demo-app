<?php

declare(strict_types=1);

namespace App\Notifications;

interface CrmNotifier
{
    public function notify(string $correlationId, string $email, ?string $phone): CrmResult;
}
