<?php

declare(strict_types=1);

use App\Http\Controllers\SpaController;
use Illuminate\Support\Facades\Route;

Route::fallback(SpaController::class)->withoutMiddleware('web');
