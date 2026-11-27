<?php

namespace App\Crs\Support;

use App\Crs\Models\Category;
use App\Crs\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Program code: P-{OFFICE}-{PROGRAM}-{YEAR}-{SEQUENCE}, e.g. P-KE-EDU-2026-00001.
 *
 *  P         programs
 *  OFFICE    2-letter office code (see OFFICES)
 *  PROGRAM   3-letter program type, taken from the sector's "code" (sub-sector code wins
 *            over the main sector's code, so a sub-sector such as Economic Empowerment
 *            can be LCD inside "Education & Livelihood")
 *  YEAR      the project's year from the sheet: the year in its Serial No. (42.2026),
 *            otherwise its Start Date year, otherwise the year it was entered in CRS
 *  SEQUENCE  5 digits, one running number per year across all offices and programs
 *
 * The code is generated once and then stays the same, even if the office or sector
 * changes later. Only users with the "Edit:ProjectCode" permission can change it.
 */
class ProjectCode
{
    public const PERMISSION = 'Edit:ProjectCode';

    /** Office field value => 2-letter office code. */
    public const OFFICES = [
        'Head_office' => 'US',
        'hub_lnternational' => 'IH',
        'Kenya_office' => 'KE',
        'Somalia_office' => 'SO',
        'palestine_office' => 'PS',
        'Turkey_office' => 'TR',
        'Pakistan_office' => 'PK',
        'Jordan_office' => 'JO',
        'Lebanon_office' => 'LB',
    ];

    /** Program types agreed with the client (stored on categories.code). */
    public const PROGRAMS = [
        'WSH' => 'WASH',
        'EMR' => 'Emergency Relief',
        'FSN' => 'Food Security & Nutrition',
        'HCR' => 'Healthcare',
        'EDU' => 'Education',
        'ISG' => 'Islamic Giving',
        'LCD' => 'Livelihoods & Community Development',
    ];

    public const PATTERN = '/^P-[A-Z]{2}-[A-Z]{3}-\d{4}-\d{5}$/';

    public static function isValid(?string $code): bool
    {
        return is_string($code) && preg_match(self::PATTERN, $code) === 1;
    }

    public static function officeCode(?string $office): ?string
    {
        return $office ? (self::OFFICES[$office] ?? null) : null;
    }

    /** Sub-sector code if it has one, otherwise the main sector's code. */
    public static function programCode(?int $categoryId, ?int $subCategoryId): ?string
    {
        foreach ([$subCategoryId, $categoryId] as $id) {
            if ($id && ($code = Category::query()->whereKey($id)->value('code'))) {
                return strtoupper($code);
            }
        }

        return null;
    }

    /** "P-KE-EDU-2026-" or null when office or program type is missing. */
    public static function prefixFor(Project $project): ?string
    {
        $office = self::officeCode($project->office);
        $program = self::programCode($project->category_id, $project->sub_category_id);
        if (! $office || ! $program) {
            return null;
        }

        $year = self::yearFor($project->serial_no, $project->start_date, $project->created_at);

        return "P-{$office}-{$program}-{$year}-";
    }

    /**
     * The project's year as in the sheet: Serial No. year, else Start Date year
     * (only if it is a real year, 2000-2100), else the year it was entered in CRS.
     */
    public static function yearFor(?string $serialNo, mixed $startDate, mixed $createdAt): string
    {
        if ($serialNo && preg_match('/\.(\d{4})$/', $serialNo, $m) && (int) $m[1] >= 2000 && (int) $m[1] <= 2100) {
            return $m[1];
        }

        if ($startDate) {
            $y = (int) substr($startDate instanceof \DateTimeInterface ? $startDate->format('Y-m-d') : (string) $startDate, 0, 4);
            if ($y >= 2000 && $y <= 2100) {
                return (string) $y;
            }
        }

        if ($createdAt) {
            return substr($createdAt instanceof \DateTimeInterface ? $createdAt->format('Y-m-d') : (string) $createdAt, 0, 4);
        }

        return now()->format('Y');
    }

    /** Next free 5-digit number for the year (deleted projects included, numbers are never reused). */
    public static function nextSequence(int|string $year): int
    {
        $max = DB::table('crs_projects')
            ->where('project_code', 'like', "P-%-%-{$year}-%")
            ->selectRaw('MAX(CAST(RIGHT(project_code, 5) AS UNSIGNED)) as m')
            ->value('m');

        return ((int) $max) + 1;
    }

    /** A new code for the project, or null when office / program type is not set yet. */
    public static function generate(Project $project): ?string
    {
        $prefix = self::prefixFor($project);
        if (! $prefix) {
            return null;
        }

        $year = substr($prefix, -5, 4);

        return $prefix . str_pad((string) self::nextSequence($year), 5, '0', STR_PAD_LEFT);
    }

    /**
     * Give a code to every project that has none yet. Year = the project's year from the
     * sheet (see yearFor). Within a year, numbers follow Start Date, then ID.
     * Projects without an office or a sector code are skipped. Query builder only:
     * no model events, audit entries or updated_at change.
     *
     * @return int number of projects coded
     */
    public static function backfill(): int
    {
        $sectorCodes = DB::table('categories')->whereNotNull('code')->pluck('code', 'id');

        // Loaded once (a few thousand small rows): paginating with chunk() while updating
        // the filtered column would skip rows.
        $rows = DB::table('crs_projects')
            ->whereNull('project_code')
            ->get(['id', 'serial_no', 'office', 'category_id', 'sub_category_id', 'start_date', 'created_at'])
            ->map(function ($p) use ($sectorCodes) {
                $p->office_code = self::officeCode($p->office);
                $p->program_code = $sectorCodes[$p->sub_category_id] ?? $sectorCodes[$p->category_id] ?? null;
                $p->year = self::yearFor($p->serial_no, $p->start_date, $p->created_at);

                return $p;
            })
            ->filter(fn ($p) => $p->office_code && $p->program_code)
            // Year, then Start Date (empty dates last), then ID.
            ->sort(fn ($a, $b) => [$a->year, $a->start_date === null, (string) $a->start_date, $a->id]
                <=> [$b->year, $b->start_date === null, (string) $b->start_date, $b->id]);

        $next = [];
        $count = 0;

        DB::transaction(function () use ($rows, &$next, &$count) {
            foreach ($rows as $p) {
                $next[$p->year] ??= self::nextSequence($p->year);
                $code = sprintf('P-%s-%s-%s-%05d', $p->office_code, strtoupper($p->program_code), $p->year, $next[$p->year]++);
                DB::table('crs_projects')->where('id', $p->id)->update(['project_code' => $code]);
                $count++;
            }
        });

        return $count;
    }
}
