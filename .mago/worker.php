<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

new Mago\Sdk\Worker(Kaly\Mago\KalyExtension::create(rules: [
    new Kaly\Mago\Rule\NoExitRule(allowedFiles: ['tests/bootstrap.php', 'tests/Support/database-probe.php']),
    new Kaly\Mago\Rule\NoImplicitClockReadRule(sourceRoots: ['src', 'modules']),
    new Kaly\Mago\Rule\NoSourceScanTestRule(),
    new Kaly\Mago\Rule\PreferListHelperRule(),
    new Kaly\Mago\Rule\NoNestedArrayPipelineRule(),
    new Kaly\Mago\Rule\TplEscapedOutputRule(),
]))->run();
