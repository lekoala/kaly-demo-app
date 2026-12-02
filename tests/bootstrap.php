<?php

declare(strict_types=1);

/**
 * The explicit test environment, loaded by kaly-tests before discovery.
 *
 * The application never reads `.env.local` in tests: every value that can
 * change the composition is set here, so a local override cannot quietly make
 * a test pass or fail.
 */
$_ENV['IGNORE_DOT_ENV'] = '1';
$_ENV['APP_DEBUG'] = 'false';
$_ENV['APP_TIMEZONE'] = 'UTC';
$_ENV['APP_LOCALES'] = 'en';
$_ENV['DATABASE_URL'] = 'postgresql://kaly:kaly@127.0.0.1:55433/kaly_demo_app_test';
$_ENV['MAILER_DSN'] = 'null://default';
$_ENV['MAILER_FROM'] = 'no-reply@example.test';
$_ENV['WORKER_QUEUES'] = 'contact';

// Observability is a development companion, never a test dependency.
$_ENV['SENTRY_DSN'] = '';
$_ENV['MONOLOG_SOCKET_URL'] = '';
$_ENV['PROFILER_ENDPOINT'] = '';
$_ENV['SMS_ENDPOINT'] = '';
$_ENV['CRM_ENDPOINT'] = '';
$_ENV['HTTP_CLIENT_PROXY'] = '';
