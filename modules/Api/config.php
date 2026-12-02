<?php

declare(strict_types=1);

use Api\Http\ApiRequestPolicy;
use Kaly\Core\Module;
use Kaly\Di\Definitions;
use Kaly\Http\Middleware\JsonBodyParser;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * The machine surface of the application.
 *
 * It is a module like any other: it owns an entry point, a versioned route
 * table and its own request policy. It composes the Pages CMS and the Docs
 * contact workflow instead of duplicating them.
 */
return static function (Module $module, Definitions $di): void {
    $module
        ->mount('api')
        // Explicit routes only: an API whose reachability depends on public
        // method names is one refactor away from an accidental endpoint.
        ->withoutConventionRouting()
        // Both run after routing: a 404 or 405 keeps its meaning, and a
        // malformed body never hides a method that the route does not allow.
        ->middleware(ApiRequestPolicy::class, JsonBodyParser::class);

    // The JSON body parser is generic; this application decides that the API
    // accepts objects only, because every v1 write body is an object.
    $di->set(
        JsonBodyParser::class,
        static function (ContainerInterface $container): JsonBodyParser {
            $streams = $container->get(StreamFactoryInterface::class);
            if (!$streams instanceof StreamFactoryInterface) {
                throw new \LogicException('The container must provide a PSR-17 stream factory');
            }

            return new JsonBodyParser(allowArrays: false, streams: $streams);
        },
    );
};
