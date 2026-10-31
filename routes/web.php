<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// The site is only the back office, so the bare address goes straight to
// it: the panel sends a guest to the login page and a signed-in user to
// the dashboard.
Route::redirect('/', '/admin');
