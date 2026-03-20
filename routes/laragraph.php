<?php

use Illuminate\Support\Facades\Route;
use LaraGraph\Http\Controllers\LaraGraphController;
use LaraGraph\Http\Controllers\LaraGraphAssetController;
use LaraGraph\Http\Middleware\LaraGraphEnvironmentMiddleware;

// All LaraGraph routes are wrapped in the environment guard middleware.
// This ensures they are COMPLETELY inaccessible outside APP_ENV=local.

Route::group([
    'prefix'     => config('laragraph.route_prefix', 'laragraph'),
    'middleware' => array_merge(
        config('laragraph.middleware', ['web']),
        [LaraGraphEnvironmentMiddleware::class]
    ),
], function () {

    // ── Assets (fallback, no vendor:publish required) ──
    Route::get('/assets/{type}/{file}', [LaraGraphAssetController::class, 'serve'])
        ->where('type', 'css|js')
        ->where('file', '[A-Za-z0-9._-]+')
        ->name('laragraph.asset');

    // ── UI ──────────────────────────────────────────
    Route::get('/', [LaraGraphController::class, 'index'])
        ->name('laragraph.index');

    // ── API ─────────────────────────────────────────
    Route::prefix('api')->group(function () {

        // Full graph (nodes + edges)
        Route::get('/graph', [LaraGraphController::class, 'graph'])
            ->name('laragraph.api.graph');

        // Lazy-load table details + records (Data Inspector)
        Route::get('/table/{modelId}', [LaraGraphController::class, 'tableDetails'])
            ->name('laragraph.api.table');

        // N+1 detection report
        Route::get('/n1',    [LaraGraphController::class, 'n1Report'])
            ->name('laragraph.api.n1.report');

        Route::delete('/n1', [LaraGraphController::class, 'n1Clear'])
            ->name('laragraph.api.n1.clear');
    });
});
