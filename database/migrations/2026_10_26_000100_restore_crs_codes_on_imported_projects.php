<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Wells imported from the CRS were given WMS-style IDs (PAK-CW-2026-0262).
 * The client wants one coding system, so each takes back its CRS code
 * (P-PK-WSH-2026-00021), read from the note the import left on it.
 *
 * Wells that shared one CRS programme become CODE-1, CODE-2, ... Codes
 * not in the CRS format (PROJ287) are left alone. The old ID is kept in
 * the note, which is also what lets this be rolled back.
 */
return new class extends Migration
{
    private const CRS_CODE = '/^P-[A-Z]{2}-[A-Z]{3}-\d{4}-\d{5}$/';

    private const MARKER = ' Earlier WMS ID: %s.';

    public function up(): void
    {
        $projects = DB::table('projects')
            ->where('entry_source', 'imported')
            ->get(['id', 'project_id', 'entry_note']);

        DB::transaction(function () use ($projects) {
            foreach ($projects as $project) {
                $note = (string) $project->entry_note;

                if (! preg_match('/CRS program code: (\S+)\./', $note, $code)
                    || ! preg_match(self::CRS_CODE, $code[1])) {
                    continue;
                }

                $target = preg_match('/Well (\d+) of (\d+)\./', $note, $well) && (int) $well[2] > 1
                    ? "{$code[1]}-{$well[1]}"
                    : $code[1];

                if ($target === $project->project_id
                    || DB::table('projects')->where('project_id', $target)->exists()) {
                    continue;
                }

                DB::table('projects')->where('id', $project->id)->update([
                    'project_id' => $target,
                    'entry_note' => $note.sprintf(self::MARKER, $project->project_id),
                ]);
            }
        });
    }

    public function down(): void
    {
        $projects = DB::table('projects')
            ->where('entry_note', 'like', '%Earlier WMS ID: %')
            ->get(['id', 'entry_note']);

        DB::transaction(function () use ($projects) {
            foreach ($projects as $project) {
                if (! preg_match('/ Earlier WMS ID: (\S+)\.$/', (string) $project->entry_note, $old)) {
                    continue;
                }

                DB::table('projects')->where('id', $project->id)->update([
                    'project_id' => $old[1],
                    'entry_note' => substr((string) $project->entry_note, 0, -strlen($old[0])),
                ]);
            }
        });
    }
};
