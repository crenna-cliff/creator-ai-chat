<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

function makeDatabaseUnreachable(): void
{
    config(['database.connections.pgsql.host' => 'unreachable.invalid']);
    DB::purge();
}

it('reports liveness on /up without touching the database', function () {
    makeDatabaseUnreachable();

    get('/up')->assertOk();
});

it('reports readiness when the database is reachable', function () {
    getJson('/ready')->assertOk()->assertJson(['status' => 'ok']);
});

it('reports 503 on /ready while the database is unreachable', function () {
    makeDatabaseUnreachable();

    getJson('/ready')->assertStatus(503)->assertHeader('Content-Type', 'application/problem+json')->assertJsonPath('status', 503)->assertJsonPath('title', 'Service unavailable');
});
