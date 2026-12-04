<?php

declare(strict_types=1);

use App\Http\Controllers\ChooseLocationController;
use App\Http\Controllers\LauncherController;
use App\Http\Controllers\PartnerAgreementController;
use App\Http\Controllers\PrintAgreementController;
use App\Http\Controllers\PrintFieldFormController;
use App\Http\Controllers\PrintProjectReportController;
use App\Http\Controllers\PrintWelcomeController;
use App\Http\Controllers\ProjectDocumentFileController;
use App\Http\Middleware\EnsureCanOpenModule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// One sign-in for both modules (merge mockup, screen 1). The page itself is
// the wells panel's login, which lets in anyone with a role in either module.
Route::redirect('/login', '/wells/login')->name('login');

// The wells module lived at /admin until 29 November 2026. Bookmarks,
// emails and notifications already sent still point there, so every old
// address is sent on to the same page under /wells, query string kept.
Route::get('/admin/{path?}', function (Request $request, ?string $path = null) {
    $query = $request->getQueryString();

    return redirect('/wells'.($path !== null ? '/'.$path : '').($query ? '?'.$query : ''), 301);
})->where('path', '.*');

// The launcher: a guest is sent to the sign-in, someone with one module
// straight into it, someone with both picks one.
Route::get('/', LauncherController::class)->middleware('auth')->name('home');

// A well's agreement, laid out for printing. Signed-in users only; the
// controller checks the user may open that well.
Route::get('/wells/agreements/{contract}/print', PrintAgreementController::class)
    ->middleware(['auth', EnsureCanOpenModule::class.':admin'])
    ->name('agreements.print');

// A well's final or donor report, and a filled field form, laid out for
// printing. Signed-in users only; the controllers check access.
Route::get('/wells/projects/{project}/reports/{report}/print', PrintProjectReportController::class)
    ->middleware(['auth', EnsureCanOpenModule::class.':admin'])
    ->name('reports.print');
Route::get('/wells/field-forms/{record}/print', PrintFieldFormController::class)
    ->middleware(['auth', EnsureCanOpenModule::class.':admin'])
    ->name('field-forms.print');

// A partner's annual agreement, to print, and its signed copy. Staff only;
// the controller checks the policy.
Route::get('/wells/partner-agreements/{agreement}/print', [PartnerAgreementController::class, 'print'])
    ->middleware(['auth', EnsureCanOpenModule::class.':admin'])
    ->name('partner-agreements.print');
Route::get('/wells/partner-agreements/{agreement}/file', [PartnerAgreementController::class, 'file'])
    ->middleware(['auth', EnsureCanOpenModule::class.':admin'])
    ->name('partner-agreements.file');

// The Welcome page's figures for its filters, to print or save as PDF.
// Staff only; the controller refuses partners.
Route::get('/wells/welcome/print', PrintWelcomeController::class)
    ->middleware(['auth', EnsureCanOpenModule::class.':admin'])
    ->name('welcome.print');

// An uploaded document, only for a signed-in user who may see it.
Route::get('/wells/documents/{document}/file', ProjectDocumentFileController::class)
    ->middleware(['auth', EnsureCanOpenModule::class.':admin'])
    ->name('documents.file');

// Where a partner or office chooses a well's location, from the link in
// the email. No login: the token is the key. Throttled, since it is public.
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/choose-location/{token}', [ChooseLocationController::class, 'show'])->name('choose-location.show');
    Route::post('/choose-location/{token}', [ChooseLocationController::class, 'store'])->name('choose-location.store');
});

// The CRS module's own routes.
require __DIR__.'/crs.php';
