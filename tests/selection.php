<?php

declare(strict_types=1);

use Kaly\Tests\Selection\SelectionConfig;

return SelectionConfig::create()
    ->tests('tests')
    ->map('modules/Pages', 'tests/Pages')
    // Docs links to CMS pages through Pages\PageUrlGenerator.
    ->map('modules/Pages', 'tests/Docs')
    ->map('modules/Docs', 'tests/Docs')
    ->map('modules/Pages/templates', 'tests/Pages')
    ->map('modules/Docs/templates', 'tests/Docs')
    ->invalidateOn(
        'bootstrap.php',
        'composer.json',
        'composer.lock',
        'mago.toml',
        'migrations',
        'src',
        'templates',
    );
