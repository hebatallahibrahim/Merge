<?php

declare(strict_types=1);

use App\Http\Controllers\ChooseLocationController;
use App\Http\Controllers\PartnerAgreementController;
use App\Http\Controllers\PrintAgreementController;
use App\Http\Controllers\PrintFieldFormController;
use App\Http\Controllers\PrintProjectReportController;
use App\Http\Controllers\PrintWelcomeController;
use App\Http\Controllers\ProjectDocumentFileController;
use Illuminate\Support\Facades\Route;

// The site is only the back office, so the bare address goes straight to
// it: the panel sends a guest to the login page and a signed-in user to
// the dashboard.
Route::redirect('/', '/admin');

// A well's agreement, laid out for printing. Signed-in users only; the
// controller checks the user may open that well.
Route::get('/admin/agreements/{contract}/print', PrintAgreementController::class)
    ->middleware('auth')
    ->name('agreements.print');

// A well's final or donor report, and a filled field form, laid out for
// printing. Signed-in users only; the controllers check access.
Route::get('/admin/projects/{project}/reports/{report}/print', PrintProjectReportController::class)
    ->middleware('auth')
    ->name('reports.print');
Route::get('/admin/field-forms/{record}/print', PrintFieldFormController::class)
    ->middleware('auth')
    ->name('field-forms.print');

// A partner's annual agreement, to print, and its signed copy. Staff only;
// the controller checks the policy.
Route::get('/admin/partner-agreements/{agreement}/print', [PartnerAgreementController::class, 'print'])
    ->middleware('auth')
    ->name('partner-agreements.print');
Route::get('/admin/partner-agreements/{agreement}/file', [PartnerAgreementController::class, 'file'])
    ->middleware('auth')
    ->name('partner-agreements.file');

// The Welcome page's figures for its filters, to print or save as PDF.
// Staff only; the controller refuses partners.
Route::get('/admin/welcome/print', PrintWelcomeController::class)
    ->middleware('auth')
    ->name('welcome.print');

// An uploaded document, only for a signed-in user who may see it.
Route::get('/admin/documents/{document}/file', ProjectDocumentFileController::class)
    ->middleware('auth')
    ->name('documents.file');

// Where a partner or office chooses a well's location, from the link in
// the email. No login: the token is the key. Throttled, since it is public.
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/choose-location/{token}', [ChooseLocationController::class, 'show'])->name('choose-location.show');
    Route::post('/choose-location/{token}', [ChooseLocationController::class, 'store'])->name('choose-location.store');
});
