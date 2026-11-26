<?php

declare(strict_types=1);

use App\Http\Controllers\ConversationController;
use App\Http\Controllers\CreatorSettingsController;
use App\Http\Controllers\HandoffController;
use App\Http\Controllers\MarketController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\MetricsController;
use App\Http\Controllers\MyCreatorsController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\ReplyModeController;
use App\Http\Controllers\ReplyRetryController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\ThreadController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:10,1');
Route::post('/login/token', [SessionController::class, 'storeToken'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [SessionController::class, 'destroy']);
    Route::get('/me', [SessionController::class, 'show']);

    Route::get('/me/creators', [MyCreatorsController::class, 'index']);

    Route::get('/conversations', [ConversationController::class, 'index']);
    Route::post('/conversations', [ConversationController::class, 'store']);
    Route::get('/conversations/by-handle/{handle}', [ConversationController::class, 'showByHandle']);

    Route::get('/threads/{conversation}', [ThreadController::class, 'show']);
    Route::post('/threads/{conversation}/messages', [MessageController::class, 'store']);
    Route::post('/threads/{conversation}/retry', [ReplyRetryController::class, 'store']);
    Route::post('/threads/{conversation}/takeover', [ReplyModeController::class, 'takeOver']);
    Route::post('/threads/{conversation}/release', [ReplyModeController::class, 'release']);
    Route::post('/threads/{conversation}/resume-ai', [ReplyModeController::class, 'resume']);

    Route::put('/threads/{conversation}/shopping-country', [MarketController::class, 'saveShoppingCountry']);
    Route::put('/threads/{conversation}/demo-location', [MarketController::class, 'setDemoLocation']);

    Route::post('/offers/{offer}/accept', [OfferController::class, 'accept']);
    Route::post('/offers/{offer}/decline', [OfferController::class, 'decline']);

    Route::get('/inbox', [HandoffController::class, 'index']);
    Route::post('/handoffs/{handoff}/claim', [HandoffController::class, 'claim']);
    Route::post('/handoffs/{handoff}/reply', [HandoffController::class, 'reply']);
    Route::post('/handoffs/{handoff}/answer', [HandoffController::class, 'answer']);

    Route::get('/metrics', [MetricsController::class, 'show']);

    Route::put('/creator/ai-pause', [CreatorSettingsController::class, 'pause']);
    Route::put('/creator/avatar', [CreatorSettingsController::class, 'avatar']);
});
