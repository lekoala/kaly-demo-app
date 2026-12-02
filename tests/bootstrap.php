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
$_ENV['DATABASE_URL'] = 'postgresql://kaly:kaly@127.0.0.1:55433/kaly_witness_test';
$_ENV['MAILER_DSN'] = 'null://default';
$_ENV['MAILER_FROM'] = 'no-reply@example.test';
$_ENV['WORKER_QUEUES'] = 'contact';
