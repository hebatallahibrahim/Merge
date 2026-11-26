<?php

namespace App\Crs\Services\Users;

use App\Crs\Models\User;
use GdImage;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use RuntimeException;
use Throwable;

final class UserAvatar
{
    public const MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    private const MAX_KILOBYTES = 5120;
    private const MAX_PIXELS = 16_000_000;
    private const THUMBNAIL_SIZE = 512;
    private const PREVIEW_MAX_EDGE = 1440;
    private const PREVIEW_TARGET_BYTES = 400 * 1024;

    public static function uploadLimitKilobytes(): int
    {
        $uploadLimit = ini_parse_quantity((string) ini_get('upload_max_filesize'));
        $postLimit = ini_parse_quantity((string) ini_get('post_max_size'));
        $limits = [self::MAX_KILOBYTES * 1024];

        if ($uploadLimit > 0) {
            $limits[] = $uploadLimit;
        }

        if ($postLimit > 0) {
            $limits[] = max(1024, $postLimit - 16384);
        }

        return max(1, intdiv(min($limits), 1024));
    }

    public static function path(int $userId, string $version): string
    {
        return "user-avatars/{$userId}/{$version}.webp";
    }

    public static function originalPath(string $thumbnailPath): string
    {
        return $thumbnailPath . '.original';
    }

    public static function previewPath(string $thumbnailPath): string
    {
        return $thumbnailPath . '.preview.webp';
    }

    public function replace(User $user, UploadedFile $photo): void
    {
        [$thumbnail, $preview] = $this->encodePhoto($photo, $this->readPhoto($photo));
        $path = self::path((int) $user->getKey(), (string) Str::uuid());
        $disk = Storage::disk('local');

        try {
            if (! $disk->put($path, $thumbnail) || ! $disk->put(self::previewPath($path), $preview)) {
                throw ValidationException::withMessages(['photo' => 'The photo could not be saved. Try again.']);
            }

            $this->updatePath($user, $path);
        } catch (Throwable $exception) {
            $this->deleteFiles($path);
            throw $exception;
        }
    }

    public function remove(User $user): void
    {
        $this->updatePath($user, null);
    }

    private function updatePath(User $user, ?string $path): void
    {
        DB::transaction(function () use ($user, $path): void {
            $account = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $previous = $account->getAvatarVersion() === null ? null : $account->avatar_path;
            $account->avatar_path = $path;
            if (! $account->save()) {
                throw new RuntimeException('Could not update the user avatar.');
            }

            if ($previous !== null && $previous !== $path) {
                DB::afterCommit(fn () => $this->deleteFiles($previous));
            }
        });

        $user->avatar_path = $path;
        $user->syncOriginalAttribute('avatar_path');
    }

    private function deleteFiles(string $path): void
    {
        try {
            if (! Storage::disk('local')->delete([$path, self::previewPath($path), self::originalPath($path)])) {
                report('Could not remove all files for an old user avatar.');
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function readPhoto(UploadedFile $photo): string
    {
        if (! $photo->isValid() || $photo->getSize() > self::MAX_KILOBYTES * 1024) {
            throw ValidationException::withMessages(['photo' => 'Upload a photo no larger than 5 MB.']);
        }

        try {
            $bytes = $photo->get();
        } catch (FileNotFoundException | FilesystemException $exception) {
            throw ValidationException::withMessages(['photo' => 'This upload is unavailable. Choose the photo again.']);
        }

        if (! is_string($bytes) || $bytes === '') {
            throw ValidationException::withMessages(['photo' => 'This upload is unavailable. Choose the photo again.']);
        }

        return $bytes;
    }

    /** @return array{string, string} */
    private function encodePhoto(UploadedFile $photo, string $bytes): array
    {
        $metadata = @getimagesizefromstring($bytes);
        if (! $metadata || ! in_array($metadata['mime'], self::MIME_TYPES, true)) {
            throw ValidationException::withMessages(['photo' => 'Upload a valid JPEG, PNG, or WebP image.']);
        }

        [$width, $height] = $metadata;
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            throw ValidationException::withMessages(['photo' => 'This photo is too large in pixels. Choose a smaller image.']);
        }

        if (! function_exists('imagewebp')) {
            throw ValidationException::withMessages(['photo' => 'Photo uploads are currently unavailable.']);
        }

        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            throw ValidationException::withMessages(['photo' => 'This image could not be opened. Choose another photo.']);
        }

        $scale = min(1.0, self::PREVIEW_MAX_EDGE / max($width, $height));
        $preview = $this->resample(
            $source,
            0,
            0,
            $width,
            $height,
            max(1, (int) round($width * $scale)),
            max(1, (int) round($height * $scale)),
        );
        unset($source);

        if ($metadata['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($photo->getRealPath(), 'IFD0', true);
            $preview = $this->orient($preview, (int) ($exif['IFD0']['Orientation'] ?? 1));
        }

        $width = imagesx($preview);
        $height = imagesy($preview);
        $crop = min($width, $height);
        $size = min(self::THUMBNAIL_SIZE, $crop);
        $thumbnail = $this->resample($preview, intdiv($width - $crop, 2), intdiv($height - $crop, 2), $crop, $crop, $size, $size);
        $encodedPreview = $this->encodeWebp($preview, 92);

        if (strlen($encodedPreview) > min(self::PREVIEW_TARGET_BYTES, strlen($bytes))) {
            $encodedPreview = $this->encodeWebp($preview, 88);
        }

        return [$this->encodeWebp($thumbnail, 85), $encodedPreview];
    }

    private function resample(GdImage $source, int $x, int $y, int $cropWidth, int $cropHeight, int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, $x, $y, $width, $height, $cropWidth, $cropHeight);

        return $image;
    }

    private function encodeWebp(GdImage $image, int $quality): string
    {
        ob_start();
        try {
            imagewebp($image, null, $quality);
            $encoded = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        if (! $encoded) {
            throw ValidationException::withMessages(['photo' => 'This image could not be processed. Choose another photo.']);
        }

        return $encoded;
    }

    private function orient(GdImage $avatar, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($avatar, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($avatar, IMG_FLIP_VERTICAL);
        }

        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };

        return $angle === 0 ? $avatar : (imagerotate($avatar, $angle, 0) ?: $avatar);
    }
}
