<?php

declare(strict_types=1);

use Kaly\Router\Router;
use Kaly\Router\RouterInterface;
use Kaly\Util\Args;

require_once dirname(__DIR__) . '/vendor/autoload.php';

$args = Args::cli(
    $argv,
    flags: [
        'json' => 'Export the routing description as JSON',
        'check' => 'Compile every route table without printing the description',
    ],
    description: 'Inspect the routing declarations',
);

try {
    /** @var \Kaly\Core\App $app */
    $app = require dirname(__DIR__) . '/bootstrap.php';
    $app->boot();

    $router = $app->container()->get(RouterInterface::class);
    if (!$router instanceof Router) {
        fwrite(STDERR, "The application router does not support inspection\n");
        exit(1);
    }

    if ($args->flag('check')) {
        $router->compile();
        fwrite(STDOUT, "All route tables compiled successfully.\n");
        exit(0);
    }

    $description = $router->describe();
    if ($args->flag('json')) {
        echo json_encode(
            $description,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ) . "\n";
        exit(0);
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

$shortClass = static function (string $class): string {
    $position = strrpos($class, '\\');
    $short = $position === false ? $class : substr($class, $position + 1);
    return preg_replace('/Controller$/', '', $short) ?? $short;
};

$routeEntries = 0;
foreach ($description['modules'] as $id => $module) {
    $mounts = [];
    foreach ($module['mount'] as $locale => $segment) {
        $prefix = $segment === '/' ? '/' : '/' . $segment;
        $mounts[] = $locale === '*' ? $prefix : $locale . ':' . $prefix;
    }
    echo $id . '  ' . implode(', ', $mounts) . "\n";

    foreach ($module['resolvers'] as $resolver) {
        if ($resolver['type'] !== 'table') {
            echo '  ' . $resolver['type'] . '  ' . $resolver['class'] . "\n";
            continue;
        }

        echo "  table\n";
        foreach ($resolver['routes'] as $route) {
            $routeEntries++;
            $methods = $route['methods'] === [] ? 'ANY' : implode(',', $route['methods']);
            $target = $shortClass($route['controller']) . '::' . $route['action'];
            printf("    %-7s %-24s %s\n", $methods, $route['path'], $target);
        }
    }
}

if ($description['claims'] !== []) {
    echo "\nClaims\n";
    foreach ($description['claims'] as $claim) {
        $routeEntries += count($claim['routes']);
        $locale = $claim['locale'] === null ? '' : ' (' . $claim['locale'] . ')';
        echo '  ' . $claim['prefix'] . $locale . '  ' . $claim['module'] . "\n";
    }
}

echo "\n"
    . count($description['modules']) . ' modules · '
    . $routeEntries . ' route entries · '
    . count($description['claims']) . " claims\n";
