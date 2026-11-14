<?php

declare(strict_types=1);

namespace App\Mail;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * The application service a task depends on.
 *
 * The task carries data; this service owns the delivery policy and the
 * message. Tests replace MailerInterface, not this service, so injection and
 * the task invocation stay real.
 */
final readonly class AcknowledgementSender
{
    public function __construct(
        private MailerInterface $mailer,
        private MailerConfig $config,
    ) {
    }

    public function send(string $to, string $name, string $messageId): void
    {
        $email = (new Email())
            ->from($this->config->from)
            ->to($to)
            ->subject('We received your message')
            ->text(sprintf(
                "Hello %s,\n\nThanks for your message. We will get back to you shortly.\n\nReference: %s\n",
                $name,
                $messageId,
            ))
            ->html(sprintf(
                '<p>Hello %s,</p><p>Thanks for your message. We will get back to you shortly.</p><p>Reference: <code>%s</code></p>',
                htmlspecialchars($name, ENT_QUOTES | ENT_HTML5),
                htmlspecialchars($messageId, ENT_QUOTES | ENT_HTML5),
            ));

        $this->mailer->send($email);
    }
}
