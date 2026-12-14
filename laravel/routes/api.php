<?php

use App\Http\Controllers\Api\V1\AlertController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CommandController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\FeedScheduleController;
use App\Http\Controllers\Api\V1\GoogleAuthController;
use App\Http\Controllers\Api\V1\HarvestLogController;
use App\Http\Controllers\Api\V1\IngestController;
use App\Http\Controllers\Api\V1\PondActivityController;
use App\Http\Controllers\Api\V1\PondControlController;
use App\Http\Controllers\Api\V1\PondController;
use App\Http\Controllers\Api\V1\PondReadingController;
use App\Http\Controllers\Api\V1\SpeciesController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register');

    Route::middleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        'throttle:oauth',
    ])->group(function (): void {
        Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect']);
        Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback']);
    });

    Route::post('/auth/google/exchange', [GoogleAuthController::class, 'exchange'])->middleware('throttle:oauth');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        Route::get('/ponds', [PondController::class, 'index']);
        Route::post('/ponds', [PondController::class, 'store'])->middleware('throttle:pond-create');
        Route::get('/ponds/{pond}', [PondController::class, 'show']);
        Route::patch('/ponds/{pond}', [PondController::class, 'update']);
        Route::delete('/ponds/{pond}', [PondController::class, 'destroy']);
        Route::get('/ponds/{pond}/latest', [PondController::class, 'latest']);
        Route::get('/ponds/{pond}/readings', [PondReadingController::class, 'index']);
        Route::get('/ponds/{pond}/readings/export', [PondReadingController::class, 'export']);
        Route::get('/ponds/{pond}/activity', [PondActivityController::class, 'activity']);
        Route::get('/ponds/{pond}/feed-logs', [PondActivityController::class, 'feedLogs']);

        Route::get('/ponds/{pond}/harvest-logs', [HarvestLogController::class, 'index']);
        Route::post('/ponds/{pond}/harvest-logs', [HarvestLogController::class, 'store']);
        Route::delete('/ponds/{pond}/harvest-logs/{harvestLog}', [HarvestLogController::class, 'destroy']);

        Route::get('/ponds/{pond}/actuators', [PondControlController::class, 'actuators']);
        Route::patch('/ponds/{pond}/actuators/{type}', [PondControlController::class, 'updateActuator']);
        Route::post('/ponds/{pond}/actuators/{type}/command', [PondControlController::class, 'sendActuatorCommand'])
            ->middleware('throttle:commands');
        Route::post('/ponds/{pond}/feed', [PondControlController::class, 'feed'])
            ->middleware('throttle:commands');
        Route::post('/ponds/{pond}/feeder/calibration', [PondControlController::class, 'calibrateFeeder']);

        Route::get('/ponds/{pond}/feed-schedules', [FeedScheduleController::class, 'index']);
        Route::post('/ponds/{pond}/feed-schedules', [FeedScheduleController::class, 'store']);
        Route::patch('/ponds/{pond}/feed-schedules/{schedule}', [FeedScheduleController::class, 'update']);
        Route::delete('/ponds/{pond}/feed-schedules/{schedule}', [FeedScheduleController::class, 'destroy']);

        Route::get('/commands/{command}', [CommandController::class, 'show'])->whereUuid('command');

        Route::get('/alerts', [AlertController::class, 'index']);
        Route::patch('/alerts/{alert}/read', [AlertController::class, 'markRead']);
        Route::post('/alerts/read-all', [AlertController::class, 'markAllRead']);
        Route::delete('/alerts/{alert}', [AlertController::class, 'destroy']);
        Route::delete('/alerts', [AlertController::class, 'clearOld']);

        Route::get('/species', [SpeciesController::class, 'index']);
        Route::get('/species/{species}/thresholds', [SpeciesController::class, 'thresholds']);

        Route::middleware('role:admin')->group(function (): void {
            Route::put('/species/{species}/thresholds', [SpeciesController::class, 'updateThresholds']);
            Route::get('/devices', [DeviceController::class, 'index']);
            Route::post('/devices', [DeviceController::class, 'store']);
            Route::post('/devices/{device}/rotate-token', [DeviceController::class, 'rotateToken']);
            Route::get('/users', [UserController::class, 'index']);
            Route::post('/users', [UserController::class, 'store']);
            Route::patch('/users/{user}', [UserController::class, 'update']);
            Route::delete('/users/{user}', [UserController::class, 'destroy']);
        });
    });

    Route::prefix('ingest')
        ->middleware(['ingest.auth', 'throttle:ingest'])
        ->group(function (): void {
            Route::post('/heartbeat', [IngestController::class, 'heartbeat']);
            Route::post('/telemetry', [IngestController::class, 'telemetry']);
            Route::post('/events', [IngestController::class, 'events']);
            Route::post('/acks', [IngestController::class, 'acks']);
            Route::post('/status', [IngestController::class, 'status']);
        });

    Route::post('/devices/heartbeat', [IngestController::class, 'heartbeat'])
        ->middleware(['ingest.auth', 'throttle:ingest']);
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/ponds', [PondController::class, 'store'])->middleware('throttle:pond-create');
});

Route::middleware(['ingest.auth', 'throttle:ingest'])->group(function (): void {
    Route::post('/devices/heartbeat', [IngestController::class, 'heartbeat']);
    Route::post('/ingest/heartbeat', [IngestController::class, 'heartbeat']);
});
