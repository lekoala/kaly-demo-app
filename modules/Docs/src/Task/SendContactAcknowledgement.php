<?php

declare(strict_types=1);

namespace Docs\Task;

use App\Mail\AcknowledgementSender;

/**
 * A persistable task: public scalar constructor parameters only, services in
 * __invoke(). It never receives the HTTP context; the recipient travels in
 * the task data.
 */
final readonly class SendContactAcknowledgement
{
    public function __construct(
        public string $messageId,
        public string $email,
        public string $name,
    ) {
    }

    public function __invoke(AcknowledgementSender $sender): void
    {
        $sender->send($this->email, $this->name, $this->messageId);
    }
}
