<?php

declare(strict_types=1);

use App\Tests\Support\TestDatabase;

require dirname(__DIR__) . '/vendor/autoload.php';

// One migration run per test process. Each test then resets rows, not the
// schema: rollback is not used because a request commits, the worker opens
// another connection, and external effects are outside any transaction.
TestDatabase::prepare();
