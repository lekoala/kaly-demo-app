<?php

declare(strict_types=1);

use App\Infrastructure\Database;
use App\Infrastructure\DatabaseConfig;
use App\Infrastructure\DbalUnitOfWork;
use App\Infrastructure\Observability\LoggerFactory;
use App\Infrastructure\Observability\NoopTracer;
use App\Infrastructure\Observability\Profiler;
use App\Infrastructure\Observability\ProfilerFactory;
use App\Infrastructure\Observability\ProfilingMiddleware;
use App\Infrastructure\Observability\SentryRequestMiddleware;
use App\Infrastructure\Observability\SentryTracer;
use App\Infrastructure\Observability\Tracer;
use App\Infrastructure\UnitOfWork;
use App\Mail\AcknowledgementSender;
use App\Mail\MailerConfig;
use App\Notifications\CrmConfig;
use App\Notifications\CrmNotifier;
use App\Notifications\HttpCrmNotifier;
use App\Notifications\HttpSmsSender;
use App\Notifications\NullCrmNotifier;
use App\Notifications\NullSmsSender;
use App\Notifications\SmsConfig;
use App\Notifications\SmsSender;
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
use Kaly\Tpl\ViewEngine;
use Kaly\Util\Env;
use Kaly\View\Adapter\KalyTplRenderer;
use Kaly\View\RendererInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport;

/**
 * The application composition shared by the web entry point, the worker and
 * the test suite. Modules own their feature services; infrastructure that is
 * genuinely transversal (database, mailer, renderer, queue) is declared here.
 */
$app = App::default(__DIR__);

if (Env::getBool(App::ENV_DEBUG)) {
    // Opt-in debug helpers; VarDumper sends them to VAR_DUMPER_SERVER.
    require_once __DIR__ . '/vendor/lekoala/kaly/src/Debug/functions.php';
}

$app->configure(static function (Definitions $di) use ($app): void {
    // Observability is opt-in: without the corresponding environment values,
    // the application keeps a null logger, a no-op tracer and no profiler.
    $environment = Env::getBool(App::ENV_DEBUG) ? 'development' : 'production';
    $sentryDsn = (string) Env::get('SENTRY_DSN', '');
    if ($sentryDsn !== '') {
        \Sentry\init([
            'dsn' => $sentryDsn,
            'environment' => $environment,
            'traces_sample_rate' => Env::getFloat('SENTRY_TRACES_SAMPLE_RATE', 1.0),
            'send_default_pii' => false,
            'http_timeout' => 1.0,
        ]);
    }

    $tracer = $sentryDsn !== '' ? new SentryTracer() : new NoopTracer();
    $di->set(Tracer::class, $tracer);

    $logger = LoggerFactory::create(
        (string) Env::get('MONOLOG_SOCKET_URL', ''),
        $tracer,
        (string) Env::get('BUGGREGATOR_PROJECT', ''),
    );
    $di->rebind(LoggerInterface::class, $logger);
    $di->rebind(App::DEBUG_LOGGER, $logger);

    if ($sentryDsn !== '') {
        $app->middleware()->incoming(new SentryRequestMiddleware($tracer, $environment));
        $app->onError(static function (\Throwable $exception): void {
            \Sentry\captureException($exception);
        });
        $app->onTerminate(static function (): void {
            \Sentry\flush();
        });
    }

    $profilerEndpoint = (string) Env::get('PROFILER_ENDPOINT', '');
    $profiler = ProfilerFactory::create(
        $profilerEndpoint,
        Env::getFloat('PROFILER_SAMPLE_RATE', 0.1),
        (string) Env::get('PROFILER_CLOCK', 'wall'),
        (string) Env::get('BUGGREGATOR_PROJECT', ''),
    );
    $di->set(Profiler::class, $profiler);
    if ($profilerEndpoint !== '') {
        $app->middleware()->incoming(new ProfilingMiddleware($profiler, $tracer, $environment));
    }

    // Scalar configuration follows the constructor names. The convention is
    // visible at the composition root instead of being repeated per value.
    $di->parametersFromEnv(DatabaseConfig::class, 'DATABASE');
    $di->parametersFromEnv(MailerConfig::class, 'MAILER');
    $di->parametersFromEnv(SmsConfig::class, 'SMS');
    $di->parametersFromEnv(CrmConfig::class, 'CRM');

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

    $di->set(ClientInterface::class, static function (ContainerInterface $c): ClientInterface {
        $options = [
            'timeout' => Env::getFloat('HTTP_CLIENT_TIMEOUT', 5.0),
            'max_duration' => Env::getFloat('HTTP_CLIENT_MAX_DURATION', 10.0),
        ];

        $proxy = (string) Env::get('HTTP_CLIENT_PROXY', '');
        if ($proxy !== '') {
            $options['proxy'] = $proxy;
        }
        if (Env::getBool('HTTP_CLIENT_INSECURE')) {
            $options['verify_peer'] = false;
            $options['verify_host'] = false;
        }

        /** @var ResponseFactoryInterface $responses */
        $responses = $c->get(ResponseFactoryInterface::class);
        /** @var StreamFactoryInterface $streams */
        $streams = $c->get(StreamFactoryInterface::class);

        return new Psr18Client(HttpClient::create($options), $responses, $streams);
    });

    $di->set(AcknowledgementSender::class, static function (ContainerInterface $c): AcknowledgementSender {
        /** @var MailerInterface $mailer */
        $mailer = $c->get(MailerInterface::class);
        /** @var MailerConfig $config */
        $config = $c->get(MailerConfig::class);
        /** @var Tracer $tracer */
        $tracer = $c->get(Tracer::class);
        /** @var LoggerInterface $logger */
        $logger = $c->get(LoggerInterface::class);

        return new AcknowledgementSender($mailer, $config, $tracer, $logger);
    });

    $di->set(SmsSender::class, static function (ContainerInterface $c): SmsSender {
        /** @var SmsConfig $config */
        $config = $c->get(SmsConfig::class);
        /** @var LoggerInterface $logger */
        $logger = $c->get(LoggerInterface::class);
        if (!$config->enabled()) {
            return new NullSmsSender($logger);
        }

        /** @var ClientInterface $client */
        $client = $c->get(ClientInterface::class);
        /** @var RequestFactoryInterface $requests */
        $requests = $c->get(RequestFactoryInterface::class);
        /** @var StreamFactoryInterface $streams */
        $streams = $c->get(StreamFactoryInterface::class);
        /** @var Tracer $tracer */
        $tracer = $c->get(Tracer::class);

        return new HttpSmsSender($client, $requests, $streams, $config, $tracer, $logger);
    });

    $di->set(CrmNotifier::class, static function (ContainerInterface $c): CrmNotifier {
        /** @var CrmConfig $config */
        $config = $c->get(CrmConfig::class);
        /** @var LoggerInterface $logger */
        $logger = $c->get(LoggerInterface::class);
        if (!$config->enabled()) {
            return new NullCrmNotifier($logger);
        }

        /** @var ClientInterface $client */
        $client = $c->get(ClientInterface::class);
        /** @var RequestFactoryInterface $requests */
        $requests = $c->get(RequestFactoryInterface::class);
        /** @var StreamFactoryInterface $streams */
        $streams = $c->get(StreamFactoryInterface::class);
        /** @var Tracer $tracer */
        $tracer = $c->get(Tracer::class);

        return new HttpCrmNotifier($client, $requests, $streams, $config, $tracer, $logger);
    });

    $di->set(RendererInterface::class, static function (): RendererInterface {
        return new KalyTplRenderer(new ViewEngine(__DIR__ . '/templates'));
    });

    $di->set(TaskRegistry::class, static fn(): TaskRegistry => new TaskRegistry()->register(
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
