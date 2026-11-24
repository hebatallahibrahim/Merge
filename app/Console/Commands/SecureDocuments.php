<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Document\Models\ProjectDocument;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Moves documents uploaded before 24 November 2026 off the public disk,
 * where anyone with the link could open them, onto the private disk,
 * where only a signed-in user with access to the well can
 * (ProjectDocumentFileController).
 *
 * Each file is copied, checked to be the same size, and only then removed
 * from the public disk. Safe to run more than once.
 */
final class SecureDocuments extends Command
{
    protected $signature = 'wms:secure-documents {--dry-run : List what would move without moving it}';

    protected $description = 'Move uploaded project documents from the public disk to the private disk';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $moved = 0;
        $missing = 0;

        $paths = ProjectDocument::query()
            ->where('source', ProjectDocument::SOURCE_UPLOAD)
            ->whereNotNull('file_path')
            ->pluck('file_path')
            ->unique();

        foreach ($paths as $path) {
            if (! $public->exists($path)) {
                $missing += $private->exists($path) ? 0 : 1;

                continue;
            }

            if ($this->option('dry-run')) {
                $this->line("would move {$path}");
                $moved++;

                continue;
            }

            $private->put($path, $public->get($path));

            if ($private->size($path) !== $public->size($path)) {
                $this->error("Copy of {$path} does not match; left where it was.");

                continue;
            }

            $public->delete($path);
            $moved++;
        }

        $this->info(($this->option('dry-run') ? 'Would move' : 'Moved')." {$moved} file(s). {$missing} document(s) point to a file found on neither disk.");

        return self::SUCCESS;
    }
}
