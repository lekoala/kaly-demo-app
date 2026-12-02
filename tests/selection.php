<?php

declare(strict_types=1);

use Kaly\Tests\Selection\SelectionConfig;

return SelectionConfig::create()
    ->tests('tests')
    ->map('modules/Pages', 'tests/Pages')
    // Docs links to CMS pages through Pages\PageUrlGenerator, but its contact
    // workflow does not: map the dependent test file, not the whole module.
    ->map('modules/Pages', 'tests/Docs/Routing.test.php')
    ->map('modules/Docs', 'tests/Docs')
    ->map('modules/Pages/templates', 'tests/Pages')
    ->map('modules/Docs/templates', 'tests/Docs')
    ->map('src/Notifications', 'tests/Notifications')
    ->map('src/Infrastructure/Observability', 'tests/Notifications')
    ->invalidateOn('bootstrap.php', 'composer.json', 'composer.lock', 'mago.toml', 'migrations', 'src', 'templates');
