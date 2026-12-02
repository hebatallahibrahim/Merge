<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/webhooks.php'));
        },
    )
    // Listeners are registered by hand in the service providers. Discovery
    // on top of that ran each one twice: two CRM updates per stage change
    // and two Donor Care tasks per closed well.
    ->withEvents(discover: false)
    ->withMiddleware(function (Middleware $middleware): void {
        // The site has no login of its own, only the panel's. A guest who
        // opens a printable agreement is sent there.
        $middleware->redirectGuestsTo('/admin/login');

        // On every response, the panel's and the webhook's included.
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
