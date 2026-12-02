<?php

declare(strict_types=1);

use App\Tests\BrokenTablesApp;
use App\Tests\Support\SuspendingProbe;
use App\Tests\Support\TestDatabase;
use App\Tests\Witness;
use Kaly\Tests\Resource\ResourceDefinitions;
use Kaly\Tests\Resource\Scope;

return ResourceDefinitions::create()
    ->factory(
        TestDatabase::class,
        static fn(): TestDatabase => TestDatabase::prepare(),
        scope: Scope::Worker,
    )
    ->factory(
        SuspendingProbe::class,
        static fn(): SuspendingProbe => new SuspendingProbe(),
    )
    ->factory(
        Witness::class,
        static fn(TestDatabase $database, SuspendingProbe $probe): Witness => Witness::boot($database, $probe),
        static function (Witness $witness): void {
            $witness->shutdown();
        },
    )
    ->factory(
        BrokenTablesApp::class,
        static fn(): BrokenTablesApp => BrokenTablesApp::boot(),
        static function (BrokenTablesApp $fixture): void {
            $fixture->shutdown();
        },
    );
