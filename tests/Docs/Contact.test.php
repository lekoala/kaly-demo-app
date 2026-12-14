<?php

declare(strict_types=1);

use App\Infrastructure\DbalUnitOfWork;
use App\Notifications\CrmResult;
use App\Tests\Witness;
use Docs\Contact\ContactInput;
use Docs\Contact\DbalContactMessageRepository;
use Docs\Contact\SubmitContactMessage;
use Docs\Task\SendContactAcknowledgement;
use Kaly\Task\ScheduledTaskDispatcher;
use Kaly\Task\TaskDispatcher;
use Symfony\Component\Mime\Email;

use function Kaly\Tests\expect;
use function Kaly\Tests\expectResponse;
use function Kaly\Tests\test;

return [
    test('a valid submission is stored and queued', function (Witness $witness): void {
        $response = $witness->client->request('POST', '/docs/contact', [
            'form' => [
                '_csrf' => $witness->csrfToken(),
                'name' => 'Ada',
                'email' => 'ada@example.test',
                'message' => 'I would like to know more about this demo app.',
            ],
        ])->response();

        expectResponse($response, 'contact submission')->toHaveStatus(303)->toHaveLocation('/docs/contact/sent');
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(1);

        expect($witness->connection->fetchOne('SELECT queue FROM kaly_tasks'))->toBe('contact');
        expect($witness->connection->fetchOne('SELECT name FROM kaly_tasks'))->toBe('contact.acknowledge');
        expect($witness->connection->fetchOne('SELECT status FROM kaly_tasks'))->toBe('pending');
        expect((string) $witness->connection->fetchOne('SELECT CAST(payload AS TEXT) FROM kaly_tasks'))
            ->toContain('ada@example.test');
    }),

    test('the worker sends through the injected application service', function (Witness $witness): void {
        $witness->client->request('POST', '/docs/contact', [
            'form' => [
                '_csrf' => $witness->csrfToken(),
                'name' => 'Ada',
                'email' => 'ada@example.test',
                'message' => 'Please acknowledge this message.',
            ],
        ])->response();

        expect($witness->mailer->count())->toBe(0);
        expect($witness->runWorker())->toBe(1);

        expect($witness->mailer->count())->toBe(1);
        $message = $witness->mailer->last();
        expect($message)->toBeInstanceOf(Email::class);
        if (!$message instanceof Email) {
            throw new RuntimeException('The recording mailer did not return an Email');
        }
        expect($message->getTo()[0]->getAddress())->toBe('ada@example.test');
        expect((string) $message->getTextBody())->toContain('Thanks for your message');
        expect($witness->connection->fetchOne('SELECT status FROM kaly_tasks'))->toBe('done');

        // The same booted application keeps serving after the worker cycle.
        expect($witness->client->request('GET', '/docs/contact/sent')->response()->getStatusCode())->toBe(200);
        expect($witness->client->request('GET', '/docs')->response()->getStatusCode())->toBe(200);
    }),

    test('invalid input is rejected before anything is stored', function (Witness $witness): void {
        $response = $witness->client->request('POST', '/docs/contact', [
            'form' => [
                '_csrf' => $witness->csrfToken(),
                'name' => 'Ada',
                'email' => 'not-an-email',
                'message' => 'This message is long enough.',
            ],
        ])->response();

        expect($response->getStatusCode())->toBe(422);
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(0);
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM kaly_tasks'))->toBe(0);
    }),

    test('a failing task is retried then succeeds', function (Witness $witness): void {
        $witness->client->request('POST', '/docs/contact', [
            'form' => [
                '_csrf' => $witness->csrfToken(),
                'name' => 'Ada',
                'email' => 'ada@example.test',
                'message' => 'A first delivery attempt will fail.',
            ],
        ])->response();

        $witness->mailer->failure = new Symfony\Component\Mailer\Exception\TransportException('The mail transport is down');
        expect($witness->runWorker())->toBe(1);

        expect($witness->connection->fetchOne('SELECT status FROM kaly_tasks'))->toBe('pending');
        expect((int) $witness->connection->fetchOne('SELECT attempts FROM kaly_tasks'))->toBe(1);
        expect((string) $witness->connection->fetchOne('SELECT last_error FROM kaly_tasks'))
            ->toContain('mail transport is down');

        // The default retry policy waits 10 seconds; make it eligible again
        // instead of sleeping.
        $witness->connection->executeStatement('UPDATE kaly_tasks SET available_at = now()');
        $witness->mailer->failure = null;

        expect($witness->runWorker())->toBe(1);
        expect($witness->mailer->count())->toBe(1);
        expect($witness->connection->fetchOne('SELECT status FROM kaly_tasks'))->toBe('done');
    }),

    test('a phone number receives an SMS and a CRM notification', function (Witness $witness): void {
        $witness->client->request('POST', '/docs/contact', [
            'form' => [
                '_csrf' => $witness->csrfToken(),
                'name' => 'Ada',
                'email' => 'ada@example.test',
                'phone' => '+32 470 12 34 56',
                'message' => 'Please acknowledge this message by SMS too.',
            ],
        ])->response();

        expect($witness->runWorker())->toBe(1);

        expect($witness->mailer->count())->toBe(1);
        expect($witness->sms->count())->toBe(1);
        expect($witness->sms->messages()[0]['to'])->toBe('+32 470 12 34 56');
        expect($witness->sms->messages()[0]['body'])->toContain('Reference:');

        expect($witness->crm->count())->toBe(1);
        expect($witness->crm->events()[0]['phone'])->toBe('+32 470 12 34 56');
        expect($witness->connection->fetchOne('SELECT phone FROM contact_messages'))->toBe('+32 470 12 34 56');
        expect($witness->connection->fetchOne('SELECT status FROM kaly_tasks'))->toBe('done');
    }),

    test('a temporary CRM failure is retried before any delivery', function (Witness $witness): void {
        $witness->crm->result = CrmResult::Retryable;
        $witness->client->request('POST', '/docs/contact', [
            'form' => [
                '_csrf' => $witness->csrfToken(),
                'name' => 'Ada',
                'email' => 'ada@example.test',
                'message' => 'The CRM is temporarily unavailable.',
            ],
        ])->response();

        expect($witness->runWorker())->toBe(1);

        expect($witness->crm->count())->toBe(1);
        expect($witness->mailer->count())->toBe(0);
        expect($witness->connection->fetchOne('SELECT status FROM kaly_tasks'))->toBe('pending');
        expect((int) $witness->connection->fetchOne('SELECT attempts FROM kaly_tasks'))->toBe(1);

        $witness->crm->result = CrmResult::Accepted;
        $witness->connection->executeStatement('UPDATE kaly_tasks SET available_at = now()');

        expect($witness->runWorker())->toBe(1);
        expect($witness->crm->count())->toBe(2);
        expect($witness->mailer->count())->toBe(1);
        expect($witness->connection->fetchOne('SELECT status FROM kaly_tasks'))->toBe('done');
    }),

    test('a definitive CRM rejection fails the task without delivery', function (Witness $witness): void {
        $witness->crm->result = CrmResult::Rejected;
        $witness->client->request('POST', '/docs/contact', [
            'form' => [
                '_csrf' => $witness->csrfToken(),
                'name' => 'Ada',
                'email' => 'ada@example.test',
                'message' => 'The CRM refuses this contact.',
            ],
        ])->response();

        expect($witness->runWorker())->toBe(1);

        expect($witness->crm->count())->toBe(1);
        expect($witness->mailer->count())->toBe(0);
        expect($witness->sms->count())->toBe(0);
        expect($witness->connection->fetchOne('SELECT status FROM kaly_tasks'))->toBe('failed');
    }),

    test('dispatch failure rolls back the message', function (Witness $witness): void {
        $connection = $witness->database->newConnection();
        $repository = new DbalContactMessageRepository($connection);

        $useCase = new SubmitContactMessage(
            $repository,
            new DbalUnitOfWork($connection),
            new class implements TaskDispatcher {
                /**
                 * @throws InvalidArgumentException
                 */
                #[\Override]
                public function dispatch(object $task): void
                {
                    throw new InvalidArgumentException('The queue is unavailable');
                }
            },
            new Kaly\Clock\FrozenClock(new DateTimeImmutable('2026-01-01T00:00:00+00:00')),
            new App\Infrastructure\Observability\NoopTracer(),
        );

        expect(static fn(): string => $useCase(new ContactInput('Ada', 'ada@example.test', 'This must not survive.')))
            ->toThrow(InvalidArgumentException::class);

        // The message insert and the task dispatch share one transaction.
        expect($repository->count())->toBe(0);
        $connection->close();
    }),

    test('the same message is deduplicated by the registry', function (Witness $witness): void {
        $dispatcher = $witness->app->container()->get(ScheduledTaskDispatcher::class);
        $task = new SendContactAcknowledgement('fixed-message-id', 'ada@example.test', 'Ada');

        $dispatcher->dispatch($task);
        $dispatcher->dispatch($task);

        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM kaly_tasks'))->toBe(1);
    }),
];
