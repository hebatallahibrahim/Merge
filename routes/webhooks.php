<?php

declare(strict_types=1);

use App\Http\Controllers\VirtuousWebhookController;
use Illuminate\Support\Facades\Route;

/*
 * Register in bootstrap/app.php:
 *
 *   ->withRouting(
 *       web: __DIR__.'/../routes/web.php',
 *       then: function () {
 *           Route::middleware('api')
 *               ->prefix('api')
 *               ->group(base_path('routes/webhooks.php'));
 *       },
 *   )
 *
 * CSRF does not apply: the request is authenticated by its signature,
 * not by a session.
 */

Route::post('/webhooks/virtuous', VirtuousWebhookController::class)
    ->name('webhooks.virtuous');
