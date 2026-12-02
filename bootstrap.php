<?php

declare(strict_types=1);

use App\Infrastructure\Database;
use App\Infrastructure\DatabaseConfig;
use App\Infrastructure\DbalUnitOfWork;
use App\Infrastructure\UnitOfWork;
use App\Mail\AcknowledgementSender;
use App\Mail\MailerConfig;
use App\Worker\WorkerConfig;
use Docs\Task\SendContactAcknowledgement;
use Doctrine\DBAL\Connection;
use Kaly\Core\App;
use Kaly\Di\Definitions;
use Kaly\Task\ScheduledTaskDispatcher;
use Kaly\Task\TaskDispatcher;
use Kaly\Tasks\Connection\DoctrineConnection;
use Kaly\Tasks\DatabaseTaskDispatcher;
use Kaly\Tasks\Store\PostgresTaskStore;
use Kaly\Tasks\TaskRegistry;
use Kaly\Util\Env;
use Kaly\View\Adapter\TwigRenderer;
use Kaly\View\RendererInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The application composition shared by the web entry point, the worker and
 * the test suite. Modules own their feature services; infrastructure that is
 * genuinely transversal (database, mailer, renderer, queue) is declared here.
 */
$app = App::default(__DIR__);

$app->configure(static function (Definitions $di): void {
    // Scalar configuration follows the constructor names. The convention is
    // visible at the composition root instead of being repeated per value.
    $di->parametersFromEnv(DatabaseConfig::class, 'DATABASE');
    $di->parametersFromEnv(MailerConfig::class, 'MAILER');

    // The queue list is an array: EnvParameters ignores arrays by design, so
    // the list is supplied explicitly while the scalar worker knobs follow
    // the convention.
    $di->parameters(WorkerConfig::class, queues: Env::getList('WORKER_QUEUES', ['contact']));
    $di->parametersFromEnv(WorkerConfig::class, 'WORKER');

    $di->set(Connection::class, static fn(ContainerInterface $c): Connection => Database::connect(
        $c->get(DatabaseConfig::class)->url,
    ));

    $di->set(UnitOfWork::class, static fn(ContainerInterface $c): UnitOfWork => new DbalUnitOfWork(
        $c->get(Connection::class),
    ));

    $di->set(MailerInterface::class, static fn(ContainerInterface $c): MailerInterface => new Mailer(
        Transport::fromDsn($c->get(MailerConfig::class)->dsn),
    ));

    $di->set(AcknowledgementSender::class, static fn(ContainerInterface $c): AcknowledgementSender => new AcknowledgementSender(
        $c->get(MailerInterface::class),
        $c->get(MailerConfig::class),
    ));

    $di->set(RendererInterface::class, static function (): RendererInterface {
        $twig = new Environment(new FilesystemLoader(__DIR__ . '/templates'), [
            'strict_variables' => true,
            'autoescape' => 'html',
        ]);

        return new TwigRenderer($twig);
    });

    $di->set(TaskRegistry::class, static fn(): TaskRegistry => (new TaskRegistry())
        ->register(
            'contact.acknowledge',
            SendContactAcknowledgement::class,
            queue: 'contact',
            deduplicateBy: 'messageId',
        ));

    $di->set(PostgresTaskStore::class, static fn(ContainerInterface $c): PostgresTaskStore => new PostgresTaskStore(
        new DoctrineConnection($c->get(Connection::class)),
    ));

    $di->set(ScheduledTaskDispatcher::class, static fn(ContainerInterface $c): ScheduledTaskDispatcher => new DatabaseTaskDispatcher(
        $c->get(PostgresTaskStore::class),
        $c->get(TaskRegistry::class),
    ));

    // One engine serves both contracts. Applications that only submit keep
    // depending on the minimal TaskDispatcher.
    $di->alias(TaskDispatcher::class, ScheduledTaskDispatcher::class);
});

return $app;
