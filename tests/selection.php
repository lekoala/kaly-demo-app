<?php

declare(strict_types=1);

use Kaly\Tests\Selection\SelectionConfig;

return SelectionConfig::create()
    ->tests('tests')
    // Modules are the unit of change. Declaring the dependencies once is more
    // accurate than a map per directory: a change in Pages selects the CMS
    // tests, plus every consumer (Docs and the API).
    ->moduleRoot('modules')
    ->module('Api', 'Docs', 'Pages')
    ->module('Docs', 'Pages')
    ->invalidateOn('bootstrap.php', 'composer.json', 'composer.lock', 'mago.toml', 'migrations', 'src', 'templates');
