<?php

namespace App\Crs\Console\Commands;

use App\Crs\Mail\BackupCreatedMail;
use Carbon\Carbon;
use Google\Client;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class BackupDatabase extends Command
{
    protected $signature = 'db:backup {--drive : Upload to Google Drive} {--type=Automatic : The trigger type (Automatic or Manual)}';

    protected $description = 'Backup the database and optionally notify or upload to Google Drive';

    public function handle()
    {
        $filename = 'backup-' . Carbon::now()->format('Y-m-d-His') . '.sql';
        $backupDir = storage_path('app/backups');
        $path = $backupDir . '/' . $filename;

        if (!file_exists($backupDir)) {
            mkdir($backupDir, 0755, true);
        }

        $tables = DB::select('SHOW TABLES');
        $output = "SET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach ($tables as $table) {
            $tableName = array_values((array) $table)[0];
            $createTable = DB::select("SHOW CREATE TABLE `$tableName`");
            $output .= "DROP TABLE IF EXISTS `$tableName`;\n";
            $output .= array_values((array) $createTable[0])[1] . ";\n\n";
            $rows = DB::table($tableName)->get();
            if ($rows->count() > 0) {
                $output .= "INSERT INTO `$tableName` VALUES\n";
                $rowsArray = [];
                foreach ($rows as $row) {
                    $values = array_map(function ($val) {
                        if (is_null($val)) {
                            return 'NULL';
                        }

                        return "'" . addslashes($val) . "'";
                    }, (array) $row);
                    $rowsArray[] = '(' . implode(',', $values) . ')';
                }
                $output .= implode(",\n", $rowsArray) . ";\n\n";
            }
        }

        $output .= "SET FOREIGN_KEY_CHECKS=1;\n";
        file_put_contents($path, $output);

        $sizeMB = round(filesize($path) / 1024 / 1024, 2);
        $sizeStr = $sizeMB . ' MB';
        $this->info("Backup created: $filename ($sizeStr)");

        // ==========================================
        // DISPATCH QUEUED EMAIL NOTIFICATION
        // ==========================================
        try {
            $backupType = $this->option('type'); // 'Automatic' or 'Manual'
            $adminEmail = config('mail.admin_address', 'admin@example.com');

            Mail::to($adminEmail)->send(new BackupCreatedMail($filename, $sizeStr, $backupType));
            $this->info("Backup notification email queued for: {$adminEmail}");
        } catch (\Exception $e) {
            $this->error('Failed to queue backup email: ' . $e->getMessage());
        }

        // ==========================================
        // OPTIONAL GOOGLE DRIVE UPLOAD
        // ==========================================
        if ($this->option('drive')) {
            $this->info('Uploading to Google Drive...');
            try {
                $credentialsPath = base_path(env('GOOGLE_DRIVE_CREDENTIALS'));
                $credentials = json_decode(file_get_contents($credentialsPath), true);

                $client = new Client;
                $client->setAuthConfig($credentials);
                $client->addScope(Drive::DRIVE_FILE);

                $service = new Drive($client);

                $fileMetadata = new DriveFile([
                    'name' => $filename,
                    'parents' => [env('GOOGLE_DRIVE_FOLDER_ID')],
                ]);

                $content = file_get_contents($path);

                $service->files->create($fileMetadata, [
                    'data' => $content,
                    'mimeType' => 'application/sql',
                    'uploadType' => 'multipart',
                    'supportsAllDrives' => true,
                ]);

                $this->info('Uploaded to Google Drive successfully!');
            } catch (\Exception $e) {
                $this->error('Google Drive upload failed: ' . $e->getMessage());
            }
        }

        return 0;
    }
}