<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

it('runs the integration tests on PostgreSQL, never SQLite', function () {
    $version = (string) DB::scalar('select version()');

    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and($version)->toContain('PostgreSQL')
        ->and(DB::scalar("select count(*) from pg_indexes where tablename = 'generations' and indexdef like '%WHERE%'"))->toBeGreaterThan(0);
});
