<?php

namespace App\Crs\Filament\Widgets;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Storage;

class BackupWidget extends Widget implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    protected string $view = 'crs.filament.widgets.backup-widget';

    public function runBackupAction(): Action
    {
        return Action::make('runBackup')
            ->label('Run Backup Now')
            ->icon('heroicon-o-play')
            ->color('primary')
            ->action(function () {
                $db = config('database.connections.mysql');

                $host = $db['host'];
                $port = $db['port'];
                $database = $db['database'];
                $username = $db['username'];
                $password = $db['password'];

                // اتصل بالـ database
                $pdo = new \PDO("mysql:host=$host;port=$port;dbname=$database", $username, $password);

                $sql = '';

                // جيب كل الـ tables
                $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);

                foreach ($tables as $table) {
                    // Create table statement
                    $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(\PDO::FETCH_ASSOC);
                    $sql .= "\n\n" . $create['Create Table'] . ";\n\n";

                    // Data
                    $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(\PDO::FETCH_ASSOC);
                    foreach ($rows as $row) {
                        $values = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote($v), $row);
                        $sql .= "INSERT INTO `$table` VALUES (" . implode(', ', $values) . ");\n";
                    }
                }

                // احفظ الملف
                $filename = 'Laravel/' . now()->format('Y-m-d-H-i-s') . '.sql';
                Storage::disk('local')->put($filename, $sql);

                Notification::make()
                    ->title('Backup completed successfully!')
                    ->success()
                    ->send();
            });
    }
    // public function runBackupAction(): Action
    // {
    //     return Action::make('run_backup')
    //         ->label('Run Backup Now')
    //         ->icon('heroicon-o-play')
    //         ->color('primary')
    //         ->url(route('backup.run'))
    //         ->openUrlInNewTab();
    // }

    // public function runBackupAction(): Action
    // {
    //     return Action::make('run_backup')

    //         ->label('Run Backup Now')
    //         ->icon('heroicon-o-play')
    //         ->color('primary')
    //         // ->requiresConfirmation()
    //         ->action(function () {
    //             // dd('action fired');

    //             \Illuminate\Support\Facades\Artisan::call('backup:run');

    //             \Filament\Notifications\Notification::make()
    //                 ->title('Backup completed successfully!')
    //                 ->success()
    //                 ->send();
    //         });
    // }
    // public function downloadBackupAction(): Action
    // {
    //     return Action::make('download_backup')
    //         ->label('Download Latest Backup')
    //         ->icon('heroicon-o-arrow-down-tray')
    //         ->color('success')
    //         ->action(function () {
    //             $files = Storage::disk('local')->files(config('app.name'));

    //             if (empty($files)) {
    //                 \Filament\Notifications\Notification::make()
    //                     ->title('No backups found!')
    //                     ->danger()
    //                     ->send();
    //                 return;
    //             }

    //             $latest = collect($files)->last();
    //             $fullPath = Storage::disk('local')->path($latest);

    //             return response()->download($fullPath, basename($latest));
    //         });
    // }
    public function downloadBackupAction(): Action
    {
        return Action::make('download_backup')
            ->label('Download Latest Backup')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('success')
            ->url(\App\Crs\Filament\Pages\BackupManager::getUrl()); // was route('backup.download'), removed (BUG-001)
        // ->openUrlInNewTab();

    }
}
