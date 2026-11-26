<?php

declare(strict_types=1);

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

function useSpaIndex(string $html): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'spa');
    file_put_contents($path, $html);
    config(['spa.index' => $path]);

    return $path;
}

it('serves the exported index.html for every client-side route', function (string $route) {
    $path = useSpaIndex('<html><body>shell</body></html>');

    get($route)
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8');

    unlink($path);
})->with(['/nova', '/inbox', '/fans', '/fans/demofan1', '/dashboard', '/settings']);

it('does not serve the shell for API or Sanctum paths', function () {
    $path = useSpaIndex('<html><body>shell</body></html>');

    getJson('/api/unknown')->assertNotFound();
    get('/sanctum/unknown')->assertNotFound();

    unlink($path);
});

it('answers 404 when no web export is present', function () {
    config(['spa.index' => '/nonexistent/index.html']);

    get('/')->assertNotFound();
});
