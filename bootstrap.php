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

    $di->set(Connection::class, static function (ContainerInterface $c): Connection {
        /** @var DatabaseConfig $config */
        $config = $c->get(DatabaseConfig::class);

        return Database::connect($config->url);
    });

    $di->set(UnitOfWork::class, static function (ContainerInterface $c): UnitOfWork {
        /** @var Connection $connection */
        $connection = $c->get(Connection::class);

        return new DbalUnitOfWork($connection);
    });

    $di->set(MailerInterface::class, static function (ContainerInterface $c): MailerInterface {
        /** @var MailerConfig $config */
        $config = $c->get(MailerConfig::class);

        return new Mailer(Transport::fromDsn($config->dsn));
    });

    $di->set(AcknowledgementSender::class, static function (ContainerInterface $c): AcknowledgementSender {
        /** @var MailerInterface $mailer */
        $mailer = $c->get(MailerInterface::class);
        /** @var MailerConfig $config */
        $config = $c->get(MailerConfig::class);

        return new AcknowledgementSender($mailer, $config);
    });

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

    $di->set(PostgresTaskStore::class, static function (ContainerInterface $c): PostgresTaskStore {
        /** @var Connection $connection */
        $connection = $c->get(Connection::class);

        return new PostgresTaskStore(new DoctrineConnection($connection));
    });

    $di->set(ScheduledTaskDispatcher::class, static function (ContainerInterface $c): ScheduledTaskDispatcher {
        /** @var PostgresTaskStore $store */
        $store = $c->get(PostgresTaskStore::class);
        /** @var TaskRegistry $registry */
        $registry = $c->get(TaskRegistry::class);

        return new DatabaseTaskDispatcher($store, $registry);
    });

    // One engine serves both contracts. Applications that only submit keep
    // depending on the minimal TaskDispatcher.
    $di->alias(TaskDispatcher::class, ScheduledTaskDispatcher::class);
});

return $app;
