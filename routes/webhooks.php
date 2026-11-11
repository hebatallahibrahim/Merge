<?php

declare(strict_types=1);

use App\Http\Controllers\DonationWebhookController;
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

// Throttled because every request, signed or not, writes a row. The
// limit is far above what Virtuous sends, and it retries what is refused.
Route::post('/webhooks/virtuous', VirtuousWebhookController::class)
    ->middleware('throttle:300,1')
    ->name('webhooks.virtuous');

// CharityStack's donation forms. Signed with a timestamp, and throttled
// for the same reason as above.
Route::post('/webhooks/donations', DonationWebhookController::class)
    ->middleware('throttle:300,1')
    ->name('webhooks.donations');
