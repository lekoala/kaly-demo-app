<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\NullHandler;
use Monolog\Handler\SocketHandler;
use Monolog\Handler\WhatFailureGroupHandler;
use Monolog\Logger;
use Monolog\Processor\PsrLogMessageProcessor;
use Psr\Log\LoggerInterface;

/**
 * Builds the application logger. A configured socket is a development
 * transport, not a requirement: failing to reach it never breaks a request.
 */
final class LoggerFactory
{
    public static function create(
        string $socketUrl,
        Tracer $tracer,
        string $project = '',
        string $channel = 'app',
    ): LoggerInterface {
        $logger = new Logger($channel);
        $logger->pushProcessor(new PsrLogMessageProcessor());
        $logger->pushProcessor(new TraceIdProcessor($tracer));
        $logger->pushProcessor(new ProjectProcessor($project));

        if ($socketUrl === '') {
            $logger->pushHandler(new NullHandler());

            return $logger;
        }

        $handler = new SocketHandler(
            $socketUrl,
            timeout: 0.5,
            writingTimeout: 0.5,
            connectionTimeout: 0.5,
            chunkSize: 10,
        );
        $handler->setFormatter(new JsonFormatter(JsonFormatter::BATCH_MODE_NEWLINES));
        $logger->pushHandler(new WhatFailureGroupHandler([$handler]));

        return $logger;
    }
}
