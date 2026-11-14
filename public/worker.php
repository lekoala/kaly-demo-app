<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$app = require dirname(__DIR__) . '/bootstrap.php';
$app->boot();

// FrankenPHP worker mode: boot once, serve every request from this instance.
// Used by Caddyfile; `public/index.php` remains the classic entry point.
$handler = static function () use ($app): void {
    $app->run();
};

while (frankenphp_handle_request($handler)) {
    gc_collect_cycles();
}
