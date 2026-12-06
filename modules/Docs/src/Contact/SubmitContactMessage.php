<?php

declare(strict_types=1);

namespace Docs\Contact;

use App\Infrastructure\Observability\Tracer;
use App\Infrastructure\UnitOfWork;
use Docs\Task\SendContactAcknowledgement;
use Kaly\Task\TaskDispatcher;
use Psr\Clock\ClockInterface;

/**
 * Stores the message and enqueues its acknowledgement in one transaction.
 *
 * The dispatcher shares the application connection, so this is a
 * transactional outbox: the task is durable with the commit and disappears
 * with a rollback. Another dispatcher on a dedicated queue connection would
 * not give that guarantee.
 */
final readonly class SubmitContactMessage
{
    public function __construct(
        private ContactMessageRepository $messages,
        private UnitOfWork $database,
        private TaskDispatcher $tasks,
        private ClockInterface $clock,
        private Tracer $tracer,
    ) {}

    public function __invoke(ContactInput $input): string
    {
        $message = new ContactMessage(
            id: bin2hex(random_bytes(16)),
            name: $input->name,
            email: $input->email,
            message: $input->message,
            phone: $input->normalizedPhone(),
            createdAt: $this->clock->now(),
        );

        $this->database->transactionally(function () use ($message): void {
            $this->messages->add($message);

            $this->tasks->dispatch(new SendContactAcknowledgement(
                messageId: $message->id,
                email: $message->email,
                name: $message->name,
                phone: $message->phone,
                sentryTrace: $this->tracer->traceparent(),
                baggage: $this->tracer->baggage(),
            ));
        });

        return $message->id;
    }
}
