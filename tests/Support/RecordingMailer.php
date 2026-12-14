<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Kaly\Mago\Attribute\TestOnly;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * The real MailerInterface contract, without a network: the application
 * service, the container binding and the task invocation stay exercised.
 */
#[TestOnly]
final class RecordingMailer implements MailerInterface
{
    /**
     * @var list<RawMessage>
     */
    private array $messages = [];

    public ?TransportExceptionInterface $failure = null;

    /**
     * @throws TransportExceptionInterface
     */
    #[\Override]
    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        $this->messages[] = $message;
    }

    /**
     * @return list<RawMessage>
     */
    public function messages(): array
    {
        return $this->messages;
    }

    public function count(): int
    {
        return count($this->messages);
    }

    public function last(): RawMessage
    {
        $key = array_key_last($this->messages);
        if ($key === null) {
            throw new \LogicException('No message was sent');
        }

        return $this->messages[$key];
    }

    public function reset(): void
    {
        $this->messages = [];
        $this->failure = null;
    }
}
