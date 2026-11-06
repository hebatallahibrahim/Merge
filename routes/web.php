<?php

declare(strict_types=1);

use App\Http\Controllers\PrintAgreementController;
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
