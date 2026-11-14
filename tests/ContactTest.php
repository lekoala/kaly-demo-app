<?php

declare(strict_types=1);

namespace App\Tests;

use App\Infrastructure\DbalUnitOfWork;
use App\Tests\Support\TestDatabase;
use Docs\Contact\DbalContactMessageRepository;
use Docs\Contact\SubmitContactMessage;
use Docs\Task\SendContactAcknowledgement;
use Kaly\Task\ScheduledTaskDispatcher;
use Kaly\Task\TaskDispatcher;
use RuntimeException;
use Symfony\Component\Mime\Email;

final class ContactTest extends IntegrationTestCase
{
    public function testAValidSubmissionIsStoredAndQueued(): void
    {
        $response = $this->client->post('/docs/contact', [
            'form' => [
                'name' => 'Ada',
                'email' => 'ada@example.test',
                'message' => 'I would like to know more about this witness.',
            ],
        ]);

        $response->assertStatus(303)->assertLocation('/docs/contact/sent');

        $this->assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM contact_messages'));

        $task = $this->connection()->fetchAssociative(
            'SELECT queue, name, status, CAST(payload AS TEXT) AS payload FROM kaly_tasks',
        );
        $this->assertIsArray($task);
        $this->assertSame('contact', $task['queue']);
        $this->assertSame('contact.acknowledge', $task['name']);
        $this->assertSame('pending', $task['status']);
        $this->assertStringContainsString('ada@example.test', (string) $task['payload']);
    }

    public function testTheWorkerSendsThroughTheInjectedApplicationService(): void
    {
        $this->client->post('/docs/contact', [
            'form' => [
                'name' => 'Ada',
                'email' => 'ada@example.test',
                'message' => 'Please acknowledge this message.',
            ],
        ])->assertStatus(303);

        $this->assertSame(0, $this->mailer->count());
        $this->assertSame(1, $this->runWorker());

        $this->assertSame(1, $this->mailer->count());
        $message = $this->mailer->last();
        $this->assertInstanceOf(Email::class, $message);
        $this->assertSame('ada@example.test', $message->getTo()[0]->getAddress());
        $this->assertStringContainsString('Thanks for your message', (string) $message->getTextBody());
        $this->assertSame('done', $this->connection()->fetchOne('SELECT status FROM kaly_tasks'));

        // The same booted application keeps serving after the worker cycle.
        $this->client->get('/docs/contact/sent')->assertStatus(200);
        $this->client->get('/docs')->assertStatus(200);
    }

    public function testInvalidInputIsRejectedBeforeAnythingIsStored(): void
    {
        $this->client->post('/docs/contact', [
            'form' => [
                'name' => 'Ada',
                'email' => 'not-an-email',
                'message' => 'This message is long enough.',
            ],
        ])->assertStatus(422);

        $this->assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM contact_messages'));
        $this->assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM kaly_tasks'));
    }

    public function testAFailingTaskIsRetriedThenSucceeds(): void
    {
        $this->client->post('/docs/contact', [
            'form' => [
                'name' => 'Ada',
                'email' => 'ada@example.test',
                'message' => 'A first delivery attempt will fail.',
            ],
        ])->assertStatus(303);

        $this->mailer->failure = new RuntimeException('The mail transport is down');
        $this->assertSame(1, $this->runWorker());

        $row = $this->connection()->fetchAssociative('SELECT status, attempts, last_error FROM kaly_tasks');
        $this->assertIsArray($row);
        $this->assertSame('pending', $row['status']);
        $this->assertSame(1, (int) $row['attempts']);
        $this->assertStringContainsString('mail transport is down', (string) $row['last_error']);

        // The default retry policy waits 10 seconds; make it eligible again
        // instead of sleeping.
        $this->connection()->executeStatement("UPDATE kaly_tasks SET available_at = now()");
        $this->mailer->failure = null;

        $this->assertSame(1, $this->runWorker());
        $this->assertSame(1, $this->mailer->count());
        $this->assertSame('done', $this->connection()->fetchOne('SELECT status FROM kaly_tasks'));
    }

    public function testDispatchFailureRollsBackTheMessage(): void
    {
        $connection = TestDatabase::newConnection();
        $repository = new DbalContactMessageRepository($connection);

        $useCase = new SubmitContactMessage(
            $repository,
            new DbalUnitOfWork($connection),
            new class implements TaskDispatcher {
                public function dispatch(object $task): void
                {
                    throw new RuntimeException('The queue is unavailable');
                }
            },
        );

        try {
            $useCase(new \Docs\Contact\ContactInput('Ada', 'ada@example.test', 'This must not survive.'));
            $this->fail('The dispatch failure should have propagated');
        } catch (RuntimeException) {
            // expected
        }

        // The message insert and the task dispatch share one transaction.
        $this->assertSame(0, $repository->count());
    }

    public function testTheSameMessageIsDeduplicatedByTheRegistry(): void
    {
        $dispatcher = $this->app->container()->get(ScheduledTaskDispatcher::class);
        $task = new SendContactAcknowledgement('fixed-message-id', 'ada@example.test', 'Ada');

        $dispatcher->dispatch($task);
        $dispatcher->dispatch($task);

        $this->assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM kaly_tasks'));
    }
}
