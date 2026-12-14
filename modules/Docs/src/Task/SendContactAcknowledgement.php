<?php

declare(strict_types=1);

namespace Docs\Task;

use App\Infrastructure\Observability\Tracer;
use App\Mail\AcknowledgementSender;
use App\Notifications\CrmNotifier;
use App\Notifications\CrmResult;
use App\Notifications\SmsSender;
use Kaly\Tasks\PermanentFailure;
use Kaly\Tasks\RetryLater;

/**
 * A persistable task: public scalar constructor parameters only, services in
 * __invoke(). It never receives the HTTP context; the recipient and the trace
 * context travel in the task data.
 */
final readonly class SendContactAcknowledgement
{
    public function __construct(
        public string $messageId,
        public string $email,
        public string $name,
        public ?string $phone = null,
        public ?string $sentryTrace = null,
        public ?string $baggage = null,
    ) {}

    public function __invoke(AcknowledgementSender $mail, SmsSender $sms, CrmNotifier $crm, Tracer $tracer): void
    {
        $tracer->continue(
            'task contact.acknowledge',
            ['correlation_id' => $this->messageId],
            $this->sentryTrace,
            $this->baggage,
            function () use ($mail, $sms, $crm): void {
                $result = $crm->notify($this->messageId, $this->email, $this->phone);
                match ($result) {
                    CrmResult::Accepted => null,
                    CrmResult::Rejected => throw new PermanentFailure('The CRM rejected the contact acknowledgement'),
                    CrmResult::Retryable => throw new RetryLater(10, 'The CRM is temporarily unavailable'),
                };

                $mail->send($this->email, $this->name, $this->messageId);

                if ($this->phone !== null) {
                    $sms->send(
                        $this->phone,
                        "Hello {$this->name}, thanks for your message. Reference: {$this->messageId}",
                        $this->messageId,
                    );
                }
            },
        );
    }
}
