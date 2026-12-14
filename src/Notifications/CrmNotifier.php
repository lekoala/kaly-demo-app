<?php

declare(strict_types=1);

namespace App\Notifications;

interface CrmNotifier
{
    /**
     * The CRM outcome decides whether the acknowledgement is sent, retried or stopped.
     *
     * @must-use
     */
    public function notify(string $correlationId, string $email, ?string $phone): CrmResult;
}
