<?php

declare(strict_types=1);

use App\Crs\Http\Controllers\ProgramCommentAttachmentController;
use App\Crs\Http\Controllers\UserAvatarController;
use Illuminate\Support\Facades\Route;

// CRS module routes outside its Filament panel, brought over from the CRS
// with /admin changed to /crs. CRS accounts sign in through the 'crs' guard.
Route::middleware('auth:crs')->group(function (): void {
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
});
