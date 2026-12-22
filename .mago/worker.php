<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$architecture = false;
if (in_array('--architecture', $argv, true)) {
    $architecture = new Kaly\Mago\Architecture\ArchitecturePolicy(
        sourceCategories: [
            'test-support' => ['tests/Support/', 'vendor/lekoala/kaly/src/Test/'],
            // A vcs install of the candidate ships kaly's own test suite,
            // unlike the packagist dist
            'test' => ['tests/', 'vendor/lekoala/kaly/tests/'],
            'production' => ['src/', 'modules/', 'migrations/', 'bin/', 'public/'],
        ],
        testSourceCategories: ['test-support', 'test'],
    );
}

new Mago\Sdk\Worker(Kaly\Mago\KalyExtension::create(
    rules: [
        new Kaly\Mago\Rule\NoExitRule(allowedFiles: [
            'tests/bootstrap.php',
            'tests/Support/database-probe.php',
        ]),
        new Kaly\Mago\Rule\NoImplicitClockReadRule(sourceRoots: ['src', 'modules']),
        new Kaly\Mago\Rule\NoSourceScanTestRule(),
        new Kaly\Mago\Rule\PreferListHelperRule(),
        new Kaly\Mago\Rule\NoNestedArrayPipelineRule(),
        new Kaly\Mago\Rule\TplEscapedOutputRule(),
    ],
    architecture: $architecture,
))->run();
