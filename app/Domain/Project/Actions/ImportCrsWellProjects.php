<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\Support\ProjectIdGenerator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * One-off move of water-well programmes out of the CRS (Baitulmaal).
 *
 * Input is the CRS "Export Data" workbook, one row per programme, keyed
 * by its column headings. Rows are translated into the shape the
 * historical importer already understands, so validation, stage
 * checklists and the all-or-nothing transaction are shared with it.
 *
 * Decisions agreed with the client:
 *
 * - One WMS project per well. A programme with Wells = 5 becomes five
 *   projects and its amounts are split between them.
 * - The CRS records no well type, so every project is a Custom Well and
 *   is corrected by hand afterwards.
 * - Statuses: Completed, Closed and Archived become Closed; Ongoing
 *   becomes Drilling; everything else waits at Donation Received. The
 *   original status is kept in the entry note.
 *
 * Every project's note carries its CRS programme code, which is how a
 * second run recognises work it has already brought across.
 */
final class ImportCrsWellProjects
{
    public const WELL_TYPE_SLUG = 'custom-well';

    private const STATUS_MAP = [
        'completed' => 'closed',
        'closed' => 'closed',
        'archived' => 'closed',
        'ongoing' => 'drilling',
        'draft' => 'donation_received',
        'pre_approval' => 'donation_received',
        'planned' => 'donation_received',
        'hold_blocked' => 'donation_received',
    ];

    /** CRS country names that the WMS spells differently. */
    private const COUNTRY_ALIASES = [
        'gambia' => 'the gambia',
        "côte d'ivoire" => 'ivory coast',
        "cote d'ivoire" => 'ivory coast',
    ];

    /** CRS link columns and the document type each becomes. */
    private const LINK_COLUMNS = [
        'documents link' => ['Documents (CRS)', 'report'],
        'project impact link' => ['Impact report (CRS)', 'report'],
        'media link' => ['Media (CRS)', 'photo'],
        'media air link' => ['Media, Air link (CRS)', 'photo'],
    ];

    private const CATEGORY_COLUMNS = [
        'main category', 'sub category', 'child category', 'project type',
        'donation category', 'donation sub category', 'donation child category',
    ];

    /** @var array<int, string> */
    private array $errors = [];

    /** @var array<string, int> Last sequence handed out per ID prefix. */
    private array $sequences = [];

    public function __construct(
        private readonly ImportHistoricalProjects $importer,
        private readonly ProjectIdGenerator $ids,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $rows  Keyed by CRS column heading.
     * @return array{
     *     imported: int,
     *     programmes: int,
     *     skipped: array<int, string>,
     *     partners_created: array<int, string>,
     *     errors: array<int, string>,
     * }
     */
    public function handle(array $rows, bool $dryRun = true): array
    {
        $this->errors = [];
        $this->sequences = [];

        $skipped = [];
        $partnersCreated = [];
        $programmes = 0;
        $projects = [];
        $documents = [];
        $seen = [];

        $wellType = WellType::where('slug', self::WELL_TYPE_SLUG)->first();

        if ($wellType === null) {
            return $this->result(0, 0, [], [], ['Well type "Custom Well" is missing. Run the ReferenceDataSeeder first.']);
        }

        DB::beginTransaction();

        try {
            foreach (array_values($rows) as $i => $raw) {
                $row = $this->normaliseKeys($raw);
                $line = $i + 2;

                if ($this->isBlankRow($row)) {
                    continue;
                }

                $code = $this->text($row['program code'] ?? null) ?? $this->text($row['submittable code'] ?? null);

                if ($code === null) {
                    $this->errors[] = "Row {$line}: no Program Code.";

                    continue;
                }

                if (! $this->isWellProgramme($row)) {
                    $skipped[] = "Row {$line} ({$code}): not a well programme.";

                    continue;
                }

                if (isset($seen[$code]) || $this->alreadyImported($code)) {
                    $skipped[] = "Row {$line} ({$code}): already imported.";

                    continue;
                }

                $seen[$code] = true;

                $country = $this->country($row['country'] ?? null);
                if ($country === null) {
                    $this->errors[] = "Row {$line} ({$code}): country not recognised: ".($this->text($row['country'] ?? null) ?? 'blank');

                    continue;
                }

                $crsStatus = $this->text($row['status'] ?? null) ?? 'blank';
                $status = self::STATUS_MAP[$this->statusKey($crsStatus)] ?? null;
                if ($status === null) {
                    $this->errors[] = "Row {$line} ({$code}): status not recognised: {$crsStatus}";

                    continue;
                }

                $wells = $this->wellCount($row['wells'] ?? null);
                if ($wells === null) {
                    $this->errors[] = "Row {$line} ({$code}): Wells must be a whole number, got ".$this->text($row['wells'] ?? null);

                    continue;
                }

                $partner = $this->text($row['partner'] ?? null);
                if ($partner !== null && $this->ensurePartner($partner, $country)) {
                    $partnersCreated[] = $partner;
                }

                $contracted = $this->money($row['award amount'] ?? null) ?? $this->money($row['donor cost'] ?? null);
                $received = $this->money($row['donor cost'] ?? null);
                $startDate = $this->date($row['start date'] ?? null);
                $endDate = $this->date($row['end date'] ?? null);
                $closed = $status === 'closed';

                $contractedShares = $this->split($contracted, $wells);
                $receivedShares = $this->split($received ?? ($closed ? $contracted : null), $wells);

                $year = (int) substr($startDate ?? $endDate ?? now()->toDateString(), 0, 4);

                for ($n = 1; $n <= $wells; $n++) {
                    $projectId = $this->idFor($code, $n, $wells, $year);

                    $projects[] = [
                        'project_id' => $projectId,
                        'country' => $country->name,
                        'well_type' => $wellType->name,
                        'partner' => $partner,
                        'village' => $this->text($row['cities'] ?? null) ?? $this->text($row['city'] ?? null),
                        'status' => $status,
                        'payment_status' => $this->paymentStatus($status, $contractedShares[$n - 1], $receivedShares[$n - 1]),
                        'contracted_amount' => $contractedShares[$n - 1],
                        'amount_received' => $receivedShares[$n - 1] ?? 0,
                        'completed_at' => $closed ? $endDate : null,
                        'closed_at' => $closed ? $endDate : null,
                        'donor_name' => $this->text($row['donor name'] ?? null),
                        'note' => $this->note($code, $crsStatus, $n, $wells, $row),
                    ];

                    foreach (self::LINK_COLUMNS as $column => [$title, $type]) {
                        $url = $this->text($row[$column] ?? null);

                        if ($url !== null && filter_var($url, FILTER_VALIDATE_URL)) {
                            $documents[] = [
                                'project_id' => $projectId,
                                'title' => $title,
                                'type' => $type,
                                'url' => $url,
                            ];
                        }
                    }
                }

                $programmes++;
            }

            if ($this->errors !== []) {
                DB::rollBack();

                return $this->result(0, 0, $skipped, [], $this->errors);
            }

            // Not a dry run inside: the importer's commit is only a
            // savepoint here, and the real decision is made below.
            $result = $this->importer->handle($projects, documents: $documents, dryRun: false);

            if ($result['errors'] !== [] || $dryRun) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();

            return $this->result(0, 0, $skipped, [], [$e->getMessage()]);
        }

        if ($result['errors'] !== []) {
            return $this->result(0, 0, $skipped, [], $result['errors']);
        }

        return $this->result(count($projects), $programmes, $skipped, array_values(array_unique($partnersCreated)), []);
    }

    // ---- rows ---------------------------------------------------

    /** @return array<string, mixed> */
    private function normaliseKeys(array $row): array
    {
        $out = [];

        foreach ($row as $key => $value) {
            $out[mb_strtolower(trim((string) $key))] = $value;
        }

        return $out;
    }

    private function isBlankRow(array $row): bool
    {
        foreach ($row as $value) {
            if ($this->text($value) !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Exports are normally filtered to wells already. When the category
     * columns are present they decide; otherwise a positive Wells count
     * does; with neither, the row is trusted.
     */
    private function isWellProgramme(array $row): bool
    {
        $hasCategory = false;

        foreach (self::CATEGORY_COLUMNS as $column) {
            $value = $this->text($row[$column] ?? null);

            if ($value === null) {
                continue;
            }

            $hasCategory = true;

            if (preg_match('/\bwells?\b/i', $value)) {
                return true;
            }
        }

        if ($hasCategory) {
            return false;
        }

        // A count that is not a number is let through, so it is reported
        // as an error rather than skipped as "not a well programme".
        if (array_key_exists('wells', $row) && $this->text($row['wells']) !== null) {
            return ! is_numeric($this->text($row['wells'])) || (float) $row['wells'] > 0;
        }

        return true;
    }

    private function alreadyImported(string $code): bool
    {
        $needle = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->codeMarker($code));

        return Project::where('entry_source', 'imported')
            ->where('entry_note', 'like', '%'.$needle.'%')
            ->exists();
    }

    private function codeMarker(string $code): string
    {
        return "CRS program code: {$code}.";
    }

    private function note(string $code, string $crsStatus, int $n, int $wells, array $row): string
    {
        $parts = ['Imported from CRS.', $this->codeMarker($code), "CRS status: {$crsStatus}."];

        if ($wells > 1) {
            $parts[] = "Well {$n} of {$wells}.";
        }

        if ($title = $this->text($row['program name'] ?? null)) {
            $parts[] = "Programme: {$title}.";
        }

        if ($reason = $this->text($row['reason'] ?? null)) {
            $parts[] = "Reason: {$reason}.";
        }

        if ($notes = $this->text($row['notes'] ?? null)) {
            $parts[] = $notes;
        }

        return implode(' ', $parts);
    }

    // ---- lookups ------------------------------------------------

    private function country(mixed $value): ?Country
    {
        $name = $this->text($value);

        if ($name === null) {
            return null;
        }

        $key = mb_strtolower($name);
        $key = self::COUNTRY_ALIASES[$key] ?? $key;

        return Country::whereRaw('LOWER(name) = ?', [$key])->first()
            ?? Country::whereRaw('LOWER(iso_code) = ? OR LOWER(iso3) = ?', [$key, $key])->first();
    }

    /** @return bool  True when the partner had to be created. */
    private function ensurePartner(string $name, Country $country): bool
    {
        $implementer = Implementer::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        $created = $implementer === null;

        $implementer ??= Implementer::create(['name' => $name, 'is_active' => true]);
        $implementer->countries()->syncWithoutDetaching([$country->getKey() => ['is_active' => true]]);
        $implementer->ensureCode();

        return $created;
    }

    /**
     * A well keeps its CRS code, so it reads the same in both systems.
     * A programme with several wells shares one CRS code, and each well
     * needs its own, so they become CODE-1, CODE-2, ...
     *
     * Rows whose code is not in the CRS format get the next WMS code for
     * the year. IDs are handed out here rather than by the importer so
     * documents can point at them.
     */
    private function idFor(string $code, int $n, int $wells, int $year): string
    {
        if (ProjectIdGenerator::isCrsCode($code)) {
            return $wells > 1 ? "{$code}-{$n}" : $code;
        }

        $first = $this->ids->generate($year);
        $prefix = substr($first, 0, -5);

        $this->sequences[$prefix] = isset($this->sequences[$prefix])
            ? $this->sequences[$prefix] + 1
            : (int) substr($first, -5);

        return $prefix.str_pad((string) $this->sequences[$prefix], 5, '0', STR_PAD_LEFT);
    }

    // ---- values -------------------------------------------------

    private function statusKey(string $status): string
    {
        return trim((string) preg_replace('/[^a-z]+/', '_', mb_strtolower($status)), '_');
    }

    private function paymentStatus(string $status, ?float $contracted, ?float $received): string
    {
        if ($status === 'closed') {
            return PaymentStatus::FullyFunded->value;
        }

        if ($contracted !== null && $contracted > 0 && $received !== null) {
            $ratio = $received / $contracted;

            return match (true) {
                $ratio >= 1 => PaymentStatus::FullyFunded->value,
                $ratio >= 0.7 => PaymentStatus::ReadyForExecution->value,
                $ratio > 0 => PaymentStatus::PartiallyFunded->value,
                default => PaymentStatus::NotFunded->value,
            };
        }

        // Drilling has started, so the funding threshold was met.
        return $status === 'drilling'
            ? PaymentStatus::ReadyForExecution->value
            : PaymentStatus::NotFunded->value;
    }

    /** Blank or zero means one well; anything else must be whole. */
    private function wellCount(mixed $value): ?int
    {
        $text = $this->text($value);

        if ($text === null) {
            return 1;
        }

        // "three" or "2 wells" read as 0 and became one well without a
        // word; a count that is not a number is reported instead.
        $clean = str_replace([',', ' '], '', $text);
        if (! is_numeric($clean)) {
            return null;
        }

        $text = $clean;

        if ((float) $text <= 0) {
            return 1;
        }

        $count = (float) $text;

        return floor($count) === $count ? (int) $count : null;
    }

    /**
     * Splits to the cent; any remainder goes on the last well so the
     * totals still match the CRS.
     *
     * @return array<int, float|null>
     */
    private function split(?float $amount, int $parts): array
    {
        if ($amount === null) {
            return array_fill(0, $parts, null);
        }

        $share = floor($amount * 100 / $parts) / 100;
        $shares = array_fill(0, $parts, $share);
        $shares[$parts - 1] = round($amount - $share * ($parts - 1), 2);

        return $shares;
    }

    private function money(mixed $value): ?float
    {
        $text = $this->text($value);

        if ($text === null) {
            return null;
        }

        $clean = str_replace([',', '$', ' '], '', $text);

        // The CRS defaults unfilled amounts to 0, so zero means unknown.
        return is_numeric($clean) && (float) $clean > 0 ? (float) $clean : null;
    }

    /** CRS exports dates as d/m/Y text; Excel may hand back a serial. */
    private function date(mixed $value): ?string
    {
        if (is_numeric($value)) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
        }

        $text = $this->text($value);

        if ($text === null) {
            return null;
        }

        foreach (['d/m/Y', 'Y-m-d'] as $format) {
            try {
                return Carbon::createFromFormat('!'.$format, $text)->toDateString();
            } catch (\Throwable) {
                // Try the next format.
            }
        }

        return null;
    }

    /** The CRS writes "-" for empty cells. */
    private function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' || $text === '-' ? null : $text;
    }

    private function result(int $imported, int $programmes, array $skipped, array $partners, array $errors): array
    {
        return [
            'imported' => $imported,
            'programmes' => $programmes,
            'skipped' => $skipped,
            'partners_created' => $partners,
            'errors' => $errors,
        ];
    }
}
