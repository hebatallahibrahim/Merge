<?php

namespace App\Crs\Filament\Pages;

use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Filament\Support\Pages\Concerns\HasPageChrome;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class BackupManager extends Page
{
    use HasPageChrome;
    use HasCustomBreadcrumbs;
    use WithPagination;

    /** Rows per page (changed from the pagination footer). */
    public int|string $perPage = 5;

    private ?array $backups = null;

    public function getBreadcrumb(): ?string
    {
        return 'Backup Manager';
    }
    // protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-archive-box';
    protected static string|UnitEnum|null $navigationGroup = 'MENU SETTINGS';

    // Must match the exact navigation label of the parent page
    protected static ?string $navigationParentItem = 'System';

    protected static ?int $navigationSort = 3;

    protected static bool $shouldRegisterNavigation = true;
    protected ?string $subheading = 'Generate, download, and manage secure backups of your application database and system files.';
    protected string $view = 'crs.filament.pages.backup-manager';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:BackupManager') ?? false;
    }

    public function getTitle(): string|Htmlable
    {
        return 'Backup Manager';
    }

    public function getBackups(): array
    {
        return $this->backups ??= $this->readBackups();
    }

    private function readBackups(): array
    {
        $backupDir = storage_path('app/backups');
        if (! is_dir($backupDir)) {
            return [];
        }

        $backups = [];
        foreach (glob($backupDir . '/*.sql') ?: [] as $file) {
            $metadata = @stat($file);
            if ($metadata === false) {
                continue;
            }

            $backups[] = [
                'filename' => basename($file),
                'size' => round($metadata['size'] / 1024 / 1024, 2) . ' MB',
                'date' => Carbon::createFromTimestamp($metadata['mtime'])->format('Y-m-d H:i:s'),
                'timestamp' => $metadata['mtime'],
            ];
        }

        usort($backups, fn ($a, $b) => $b['timestamp'] <=> $a['timestamp']);

        return $backups;
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    public function getPaginatedBackups(): LengthAwarePaginator
    {
        $all = collect($this->getBackups());

        $perPage = max(1, (int) $this->perPage);
        $lastPage = max(1, (int) ceil($all->count() / $perPage));
        // Clamp so deleting the last item on the last page doesn't leave an empty page.
        $page = min(max(1, $this->getPage()), $lastPage);

        return new LengthAwarePaginator(
            $all->forPage($page, $perPage)->values(),
            $all->count(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()],
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create_backup')
                ->label('Create Backup Now')
                ->icon('heroicon-o-archive-box-arrow-down')
                // ->color('success')
                ->action(function () {
                    $exitCode = Artisan::call('db:backup', ['--type' => 'Manual']);
                    if ($exitCode !== 0) {
                        Notification::make()->title('Backup failed')->body('See storage/logs for details.')->danger()->send();

                        return;
                    }
                    Notification::make()
                        ->title('Backup Created Successfully')
                        ->body('An email notification has been sent.')
                        ->success()
                        ->send();
                    $this->backups = null;
                    $this->resetPage();
                }),
            Action::make('downloadLatestBackup')
                ->label('Download Latest Backup')
                ->icon('heroicon-o-arrow-down-tray')
                ->visible(fn (): bool => $this->latestDownloadableBackup() !== null)
                ->action(function (): ?StreamedResponse {
                    $filename = $this->latestDownloadableBackup();

                    if ($filename === null) {
                        $this->notFound();

                        return null;
                    }

                    return $this->downloadBackup($filename);
                }),
        ];
    }

    protected function latestDownloadableBackup(): ?string
    {
        foreach ($this->getBackups() as $backup) {
            if ($this->resolveBackupPath($backup['filename']) !== null) {
                return $backup['filename'];
            }
        }

        return null;
    }

    public function restoreAction(): Action
    {
        return Action::make('restore')
            ->requiresConfirmation()
            ->modalHeading('Restore Database Backup')
            ->modalDescription('Are you sure you want to restore this backup? This action will overwrite existing database records.')
            ->modalIcon('heroicon-o-arrow-path')
            ->modalSubmitActionLabel('Yes, restore database')
            ->color('warning')
            // Restoring overwrites the whole database: Super Admin only (BUG-034).
            ->authorize(fn(): bool => auth()->user()?->hasRole('super_admin') ?? false)
            ->action(function (array $arguments) {
                $this->restoreBackup($arguments['filename'] ?? '');
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')
            ->requiresConfirmation()
            ->modalHeading('Delete Backup File')
            ->modalDescription('Are you sure you want to permanently delete this backup file? This action cannot be undone.')
            ->modalIcon('heroicon-o-trash')
            ->modalSubmitActionLabel('Yes, delete file')
            ->color('danger')
            ->action(function (array $arguments) {
                $this->deleteBackup($arguments['filename'] ?? '');
            });
    }

    /**
     * Resolve a backup file name to its absolute path, or null when it is not a
     * real backup inside storage/app/backups. Blocks path traversal such as
     * "../../.env" (BUG-005): only plain names of existing *.sql backups pass.
     */
    protected function resolveBackupPath(string $filename): ?string
    {
        if ($filename !== basename($filename) || !preg_match('/\A[A-Za-z0-9._ -]+\.sql\z/', $filename)) {
            return null;
        }

        $dir = realpath(storage_path('app/backups'));
        $path = realpath(storage_path('app/backups/' . $filename));

        if (!$dir || !$path || !str_starts_with($path, $dir . DIRECTORY_SEPARATOR) || !is_file($path)) {
            return null;
        }

        return $path;
    }

    protected function notFound(): void
    {
        Notification::make()->title('Backup file not found!')->danger()->send();
    }

    public function downloadBackup(string $filename): ?StreamedResponse
    {
        abort_unless(static::canAccess(), 403);

        $path = $this->resolveBackupPath($filename);
        if (!$path) {
            $this->notFound();

            return null;
        }

        return response()->streamDownload(function () use ($path) {
            readfile($path);
        }, basename($path));
    }

    // protected: callable only through the confirmed restore action, not directly from the browser.
    protected function restoreBackup(string $filename): void
    {
        abort_unless(auth()->user()?->hasRole('super_admin'), 403);

        $path = $this->resolveBackupPath($filename);
        if (!$path) {
            $this->notFound();

            return;
        }

        try {
            $sql = file_get_contents($path);
            // Fix invalid dates
            $sql = str_replace("'0000-00-00'", 'NULL', $sql);

            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
            DB::statement('SET SESSION sql_mode=""');
            DB::unprepared($sql);

            Notification::make()
                ->title('Restore Completed Successfully')
                ->body('Database restored from: ' . basename($path))
                ->success()
                ->send();
        } catch (\Throwable $e) {
            report($e);
            Notification::make()
                ->title('Restore Failed')
                ->body('The backup could not be restored. Details were written to the application log.')
                ->danger()
                ->send();
        } finally {
            // Always switch integrity checks back on, even after a failure.
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        }
    }

    // protected: callable only through the confirmed delete action.
    protected function deleteBackup(string $filename): void
    {
        abort_unless(static::canAccess(), 403);

        $path = $this->resolveBackupPath($filename);
        if (!$path) {
            $this->notFound();

            return;
        }

        unlink($path);
        $this->backups = null;
        $page = $this->getPaginatedBackups()->currentPage();
        if ($page !== $this->getPage()) {
            $this->setPage($page);
        }

        Notification::make()
            ->title('Backup Deleted')
            ->success()
            ->send();
    }
}
