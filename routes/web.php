<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AwardController;
use App\Http\Controllers\DrawController;
use App\Http\Controllers\PrizeController;
use App\Http\Controllers\RegistryController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app');
Route::view('/stage', 'app');

Route::prefix('api')->group(function () {
    Route::get('/csrf', fn () => ['csrf' => csrf_token()]);
    Route::post('/login', [AccessController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/stage/pair', [AccessController::class, 'pair'])->middleware('throttle:8,1');
    Route::post('/stage/channel', [AccessController::class, 'channel'])->middleware('throttle:60,1');
    Route::get('/stage/state', [DrawController::class, 'stageState']);
    Route::post('/stage/award/idle', [AwardController::class, 'returnToIdle']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AccessController::class, 'logout']);
        Route::get('/me', [AccessController::class, 'me']);
        Route::patch('/me/credentials', [AccountController::class, 'credentials'])->middleware('throttle:8,1');
        Route::get('/accounts', [AccountController::class, 'index']);
        Route::post('/accounts', [AccountController::class, 'save']);
        Route::patch('/accounts/{id}', [AccountController::class, 'save'])->whereNumber('id');
        Route::get('/dashboard', [DrawController::class, 'dashboard']);
        Route::get('/awards', [AwardController::class, 'index']);
        Route::post('/awards', [AwardController::class, 'save']);
        Route::patch('/awards/{id}', [AwardController::class, 'save'])->whereNumber('id');
        Route::post('/awards/{id}/present', [AwardController::class, 'present'])->whereNumber('id');
        Route::get('/participants/template', [RegistryController::class, 'template']);
        Route::post('/participants/import/preview', [RegistryController::class, 'preview'])->middleware('throttle:10,1');
        Route::post('/participants/import/commit', [RegistryController::class, 'commit']);
        Route::get('/participants/export', [RegistryController::class, 'export']);
        Route::get('/participants', [RegistryController::class, 'index']);
        Route::post('/participants/delete', [RegistryController::class, 'delete']);
        Route::post('/participants', [RegistryController::class, 'store']);
        Route::patch('/participants/{id}', [RegistryController::class, 'store'])->whereNumber('id');
        Route::get('/exclusions', [RegistryController::class, 'exclusionIndex']);
        Route::post('/exclusions/preview', [RegistryController::class, 'exclusionPreview'])->middleware('throttle:15,1');
        Route::post('/exclusions', [RegistryController::class, 'exclusionCommit']);
        Route::patch('/exclusions/{id}', [RegistryController::class, 'exclusionUpdate'])->whereNumber('id');
        Route::get('/prize-types', [PrizeController::class, 'types']);
        Route::post('/prize-types', [PrizeController::class, 'saveType']);
        Route::patch('/prize-types/{id}', [PrizeController::class, 'saveType'])->whereNumber('id');
        Route::get('/prizes', [PrizeController::class, 'prizes']);
        Route::post('/prizes', [PrizeController::class, 'savePrize']);
        Route::patch('/prizes/{id}', [PrizeController::class, 'savePrize'])->whereNumber('id');
        Route::get('/settings', [PrizeController::class, 'settings']);
        Route::put('/settings', [PrizeController::class, 'updateSettings']);
        Route::post('/stage/credential', [AccessController::class, 'credential'])->middleware('throttle:12,1');
        Route::post('/stage/select-prize', [DrawController::class, 'selectPrize']);
        Route::post('/stage/page', [DrawController::class, 'page']);
        Route::post('/stage/history', [DrawController::class, 'presentHistory']);
        Route::post('/stage/reset', [DrawController::class, 'reset']);
        Route::post('/draw/start', [DrawController::class, 'start'])->middleware('throttle:30,1');
        Route::post('/draw/batch/start', [DrawController::class, 'startBatch'])->middleware('throttle:30,1');
        Route::get('/draw/batch/current', [DrawController::class, 'currentBatch']);
        Route::get('/draw/history', [DrawController::class, 'history']);
        Route::get('/draw/history/categories', [DrawController::class, 'historyCategories']);
        Route::get('/draw/export', [DrawController::class, 'export']);
        Route::prefix('draw/sessions/{id}')->where(['id' => '[0-9]+'])->group(function () {
            Route::get('/', [DrawController::class, 'show']);
            foreach (['stop', 'advance', 'confirm', 'reject', 'redraw'] as $action) {
                Route::post('/'.$action, [DrawController::class, $action]);
            }
        });
    });
});
