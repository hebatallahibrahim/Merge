<?php

namespace App\Crs\Http\Controllers;

use App\Crs\Models\User;
use App\Crs\Services\Users\UserAvatar;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class UserAvatarController extends Controller
{
    public function show(User $user, string $version): StreamedResponse
    {
        return $this->serve($user, $version, preview: false);
    }

    public function preview(User $user, string $version): StreamedResponse
    {
        return $this->serve($user, $version, preview: true);
    }

    private function serve(User $user, string $version, bool $preview): StreamedResponse
    {
        abort_unless($user->getAvatarVersion() === $version, 404);

        $disk = Storage::disk('local');
        $path = $user->avatar_path;
        $type = 'image/webp';
        $filename = 'avatar.webp';

        if ($preview && $disk->exists($previewPath = UserAvatar::previewPath($path))) {
            $path = $previewPath;
        } elseif ($preview && $disk->exists($originalPath = UserAvatar::originalPath($path))) {
            $originalType = $disk->mimeType($originalPath);
            $extension = match ($originalType) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => null,
            };

            if ($extension !== null) {
                $path = $originalPath;
                $type = $originalType;
                $filename = "avatar.{$extension}";
            }
        }

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $filename, [
            'Content-Type' => $type,
            'Cache-Control' => 'private, max-age=3600, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
