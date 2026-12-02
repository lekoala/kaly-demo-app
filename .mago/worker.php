<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

(new Mago\Sdk\Worker(Kaly\Mago\KalyExtension::create(
    rules: [
        new Kaly\Mago\Rule\NoExitRule(),
        new Kaly\Mago\Rule\NoImplicitClockReadRule(
            sourceRoots: ['src', 'modules'],
        ),
    ],
)))->run();
