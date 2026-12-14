<?php

declare(strict_types=1);

namespace App\Notifications;

interface SmsSender
{
    /**
     * @param string $correlationId Business operation id, used as the provider message id
     *
     * @throws SmsDeliveryException When the transport or gateway rejects the delivery.
     */
    public function send(string $to, string $body, string $correlationId): void;
}
