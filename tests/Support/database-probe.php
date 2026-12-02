<?php

declare(strict_types=1);

use App\Tests\Support\TestDatabase;
use Kaly\Tests\Resource\RunContext;
use Kaly\Tests\Resource\WorkerContext;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$runId = $argv[1] ?? '';
$workerId = isset($argv[2]) ? (int) $argv[2] : 1;

try {
    $pid = getmypid();
    if (!is_int($pid)) {
        throw new RuntimeException('Cannot read the current process id');
    }
    $context = new WorkerContext(new RunContext($runId, 'database-probe', 1), $workerId, $pid);
    $database = TestDatabase::prepare($context);

    echo
        json_encode([
            'name' => $database->name(),
            'url' => $database->url(),
        ], JSON_THROW_ON_ERROR),
        "\n";

    $database->drop();
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
