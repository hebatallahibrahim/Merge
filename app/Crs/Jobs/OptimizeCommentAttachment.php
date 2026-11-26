<?php

namespace App\Crs\Jobs;

use App\Crs\Models\CommentAttachment;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class OptimizeCommentAttachment implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $timeout = 75;

    public int $tries = 1;

    public int $uniqueFor = 1800;

    public function __construct(public int $attachmentId) {}

    public function uniqueId(): string
    {
        return (string) $this->attachmentId;
    }

    public static function supports(string $mime, int $bytes): bool
    {
        return match ($mime) {
            'image/jpeg', 'image/png' => $bytes >= 256 * 1024,
            'video/mp4', 'video/webm' => $bytes >= 1024 * 1024,
            default => false,
        };
    }

    public function handle(): void
    {
        $attachment = CommentAttachment::find($this->attachmentId);

        if (! $attachment || $attachment->disk !== 'local' || ! self::supports($attachment->mime_type, $attachment->size)) {
            return;
        }

        $disk = Storage::disk('local');
        $source = $disk->path($attachment->path);
        if (! is_file($source)) {
            return;
        }

        $extension = match ($attachment->mime_type) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
        };
        $storedName = Str::uuid() . '.' . $extension;
        $path = dirname($attachment->path) . '/' . $storedName;
        $destination = $disk->path($path);
        $saved = false;

        try {
            $video = $attachment->previewKind() === 'video';
            $optimized = $video
                ? $this->optimizeVideo($source, $destination, $extension)
                : $this->optimizeImage($source, $destination, $extension);

            if (! $optimized || ! is_file($destination)) {
                return;
            }

            $bytes = filesize($destination);
            if ($bytes === false || $bytes <= 0 || $bytes >= $attachment->size * 0.95) {
                return;
            }

            $dimensions = $video ? null : getimagesize($destination);

            $saved = CommentAttachment::query()
                ->whereKey($attachment->id)
                ->where('path', $attachment->path)
                ->update([
                    'path' => $path,
                    'stored_name' => $storedName,
                    'size' => $bytes,
                    'width' => $dimensions[0] ?? $attachment->width,
                    'height' => $dimensions[1] ?? $attachment->height,
                ]) === 1;

            if ($saved) {
                $disk->delete($attachment->path);
            }
        } finally {
            if (! $saved && is_file($destination)) {
                $disk->delete($path);
            }
        }
    }

    private function optimizeImage(string $source, string $destination, string $extension): bool
    {
        if (! extension_loaded('gd')) {
            return false;
        }

        $dimensions = @getimagesize($source);
        if (! $dimensions || $dimensions[0] * $dimensions[1] > 20_000_000) {
            return false;
        }

        $jpeg = $extension === 'jpg';
        if ($jpeg && ! function_exists('exif_read_data')) {
            return false;
        }

        // GD decodes only the first frame of an animated PNG.
        if (! $jpeg && str_contains((string) file_get_contents($source), 'acTL')) {
            return false;
        }

        $image = $jpeg ? @imagecreatefromjpeg($source) : @imagecreatefrompng($source);
        if (! $image) {
            return false;
        }

        if ($jpeg) {
            $orientation = (int) (@exif_read_data($source, 'IFD0')['Orientation'] ?? 1);
            if (in_array($orientation, [2, 5, 7], true)) {
                imageflip($image, IMG_FLIP_HORIZONTAL);
            } elseif ($orientation === 4) {
                imageflip($image, IMG_FLIP_VERTICAL);
            }

            $rotation = match ($orientation) {
                3 => 180,
                5, 8 => 90,
                6, 7 => -90,
                default => 0,
            };

            if ($rotation !== 0) {
                $image = imagerotate($image, $rotation, 0);
                if (! $image) {
                    return false;
                }
            }
        }

        $scale = min(1, 2048 / max(imagesx($image), imagesy($image)));
        if ($scale < 1) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $image = imagescale($image, max(1, (int) round(imagesx($image) * $scale)), max(1, (int) round(imagesy($image) * $scale)));
            if (! $image) {
                return false;
            }
        }

        if (! $jpeg) {
            imagesavealpha($image, true);
        }

        return $jpeg ? imagejpeg($image, $destination, 88) : imagepng($image, $destination, 7);
    }

    private function optimizeVideo(string $source, string $destination, string $extension): bool
    {
        $binary = config('program-discussion.ffmpeg_binary') ?: (new ExecutableFinder)->find('ffmpeg');
        if (! $binary) {
            return false;
        }

        $mp4 = $extension === 'mp4';
        $encoding = $mp4
            ? ['-c:v', 'libx264', '-preset', 'fast', '-crf', '21', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart']
            : ['-c:v', 'libvpx-vp9', '-b:v', '0', '-crf', '29', '-deadline', 'good', '-cpu-used', '4', '-c:a', 'libopus', '-b:a', '96k'];

        $process = new Process([
            $binary, '-nostdin', '-v', 'error', '-protocol_whitelist', 'file',
            '-f', $mp4 ? 'mov' : 'matroska', '-i', $source,
            '-map', '0:V:0', '-map', '0:a?',
            '-vf', "scale=w='min(iw,1920)':h='min(ih,1080)':force_original_aspect_ratio=decrease:force_divisible_by=2",
            ...$encoding, $destination,
        ], timeout: 60);

        return $process->run() === 0;
    }
}
