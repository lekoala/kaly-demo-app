<?php

declare(strict_types=1);

use App\Tests\Support\TestDatabase;
use Kaly\Tests\Resource\RunContext;
use Kaly\Tests\Resource\WorkerContext;
use Kaly\Util\Env;

use function Kaly\Tests\expect;
use function Kaly\Tests\test;

function databaseTestPid(): int
{
    $pid = getmypid();
    if (!is_int($pid)) {
        throw new RuntimeException('Cannot read the current process id');
    }

    return $pid;
}

return [
    test('the database name truncates only the prefix and preserves the dsn options', function (): void {
        $base =
            'postgresql://kaly:kaly@127.0.0.1:55433/' . str_repeat('a', 80) . '?sslmode=require&application_name=probe';
        $name = TestDatabase::databaseName($base, '0123456789abcdef', 7);

        expect(strlen($name))->toBeLessThanOrEqual(63);
        expect($name)->toEndWith('_r0123456789abcdef_w7');

        $url = TestDatabase::withDatabaseName($base, $name);
        expect($url)->toContain('/' . $name . '?sslmode=require&application_name=probe');
    }),

    test('a dbname query option cannot override the worker database', function (): void {
        expect(static fn(): string => TestDatabase::withDatabaseName(
            'postgresql://kaly:kaly@127.0.0.1:55433/base?dbname=other',
            'kaly_demo_app_test_r0000000000000000_w1',
        ))->toThrow(RuntimeException::class, 'dbname');
    }),

    test('a database name that already exists is not reused or dropped', function (): void {
        $runId = 'own' . bin2hex(random_bytes(5));
        $context = new WorkerContext(new RunContext($runId, 'database-ownership', 1), 3, databaseTestPid());
        $database = TestDatabase::prepare($context);

        try {
            expect(TestDatabase::exists($database->name()))->toBeTrue();

            expect(static fn(): TestDatabase => TestDatabase::prepare($context))
                ->toThrow(RuntimeException::class, 'already exists');

            // The failed preparation did not acquire the existing database,
            // so it must not have dropped it.
            expect(TestDatabase::exists($database->name()))->toBeTrue();
        } finally {
            $database->drop();
        }

        expect(TestDatabase::exists($database->name()))->toBeFalse();
    }),

    test('two concurrent runs create distinct databases and clean them up', function (): void {
        $script = dirname(__DIR__) . '/Support/database-probe.php';
        $cwd = dirname(__DIR__, 2);
        $environment = ['DATABASE_URL' => Env::getString('DATABASE_URL')];
        $runs = [
            ['run' => 'conc' . bin2hex(random_bytes(5)), 'worker' => 1],
            ['run' => 'conc' . bin2hex(random_bytes(5)), 'worker' => 2],
        ];

        $processes = [];
        foreach ($runs as $entry) {
            $pipes = [];
            $process = proc_open(
                [PHP_BINARY, $script, $entry['run'], (string) $entry['worker']],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                $cwd,
                $environment,
            );
            if (!is_resource($process)) {
                throw new RuntimeException('Cannot start the database probe');
            }
            if (!is_resource($pipes[0] ?? null)) {
                throw new RuntimeException('Cannot open the probe stdin');
            }
            fclose($pipes[0]);
            $processes[] = ['process' => $process, 'pipes' => $pipes, 'run' => (string) $entry['run']];
        }

        $names = [];
        foreach ($processes as $entry) {
            $stdoutPipe = $entry['pipes'][1] ?? null;
            $stderrPipe = $entry['pipes'][2] ?? null;
            if (!is_resource($stdoutPipe) || !is_resource($stderrPipe)) {
                throw new RuntimeException('Cannot read the probe output');
            }

            $stdout = (string) stream_get_contents($stdoutPipe);
            $stderr = (string) stream_get_contents($stderrPipe);
            fclose($stdoutPipe);
            fclose($stderrPipe);
            $exit = proc_close($entry['process']);

            expect($exit)->toBe(0);
            expect($stderr)->toBe('');
            expect($stdout)->notToBe('');

            $payload = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
            expect($payload)->toBeArray();
            if (!is_array($payload) || !is_string($payload['name'] ?? null)) {
                throw new RuntimeException('The probe did not return a database name');
            }
            $name = $payload['name'];
            expect($name)->toContain('_r' . $entry['run'] . '_w');
            $names[] = $name;
        }

        expect(count(array_unique($names)))->toBe(2);
        foreach ($names as $name) {
            expect(TestDatabase::exists($name))->toBeFalse();
        }
    }),
];
