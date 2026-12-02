<?php

declare(strict_types=1);

/**
 * CI guard: the candidate commit was really installed, not merely resolved.
 *
 * Composer's `show` output can be satisfied by a path or dist cache that does
 * not match the checkout under test. The lock file's source.reference is the
 * commit Composer recorded, so that is what this script verifies.
 *
 * Usage: php bin/verify-installed-kaly.php <expected-sha>
 */

$expected = strtolower(trim($_SERVER['argv'][1] ?? ''));
if ($expected === '') {
    fwrite(STDERR, "Usage: php bin/verify-installed-kaly.php <expected-sha>\n");
    exit(2);
}

$lockFile = dirname(__DIR__) . '/composer.lock';
// @mago-ignore analysis:mixed-assignment
$decoded = json_decode((string) file_get_contents($lockFile), true, flags: JSON_THROW_ON_ERROR);
if (!is_array($decoded)) {
    fwrite(STDERR, "composer.lock is not a JSON object\n");
    exit(2);
}

/**
 * @var array{
 *     packages?: list<array{name?: string, version?: string, source?: array{reference?: string}}>,
 *     packages-dev?: list<array{name?: string, version?: string, source?: array{reference?: string}}>
 * } $lock
 */
$lock = $decoded;

foreach (['packages', 'packages-dev'] as $section) {
    foreach ($lock[$section] ?? [] as $package) {
        if (($package['name'] ?? null) !== 'lekoala/kaly') {
            continue;
        }

        $reference = strtolower($package['source']['reference'] ?? '');
        if ($reference !== $expected) {
            fwrite(STDERR, "Installed lekoala/kaly is {$reference}, expected {$expected}\n");
            exit(1);
        }

        $version = $package['version'] ?? 'unknown';
        fwrite(STDOUT, "Verified lekoala/kaly {$version} at {$reference}\n");
        exit(0);
    }
}

fwrite(STDERR, "lekoala/kaly is not in composer.lock\n");
exit(1);
