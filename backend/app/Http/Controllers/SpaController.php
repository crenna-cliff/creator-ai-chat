<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SpaController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        abort_if($request->is('api/*', 'sanctum/*'), 404);

        $index = config('spa.index');

        abort_unless(is_string($index) && is_file($index), 404);

        return response()->file($index, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
