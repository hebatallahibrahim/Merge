<?php

declare(strict_types=1);

use App\Crs\Http\Controllers\DashboardPdfController;
use App\Crs\Http\Controllers\ProgramCommentAttachmentController;
use App\Crs\Http\Controllers\UserAvatarController;
use App\Http\Middleware\EnsureCanOpenModule;
use Illuminate\Support\Facades\Route;

// CRS module routes outside its Filament panel, brought over from the CRS
// with /admin changed to /crs. For people with a CRS role.
Route::middleware(['auth', EnsureCanOpenModule::class.':crs'])->group(function (): void {
    // The dashboard as a PDF (CRS bf98594, 2 December 2026).
    Route::get('/crs/dashboard/pdf', DashboardPdfController::class)->name('dashboard.pdf');

    Route::get('/crs/user-avatars/{user}/{version}', [UserAvatarController::class, 'show'])
        ->whereUuid('version')
        ->name('user-avatars.show');

    Route::get('/crs/user-avatars/{user}/{version}/preview', [UserAvatarController::class, 'preview'])
        ->whereUuid('version')
        ->name('user-avatars.preview');

    Route::get(
        '/crs/program-comments/{comment}/attachments/{attachment}',
        [ProgramCommentAttachmentController::class, 'show']
    )->name('program-comments.attachments.show');

    // PDF and Excel attachments open in the browser (CRS, 28 November 2026).
    Route::get(
        '/crs/program-comments/{comment}/attachments/{attachment}/preview',
        [ProgramCommentAttachmentController::class, 'preview']
    )->name('program-comments.attachments.preview');

    Route::get(
        '/crs/program-comments/{comment}/attachments/{attachment}/pdf',
        [ProgramCommentAttachmentController::class, 'preview']
    )->defaults('format', 'pdf')->name('program-comments.attachments.pdf');
});
