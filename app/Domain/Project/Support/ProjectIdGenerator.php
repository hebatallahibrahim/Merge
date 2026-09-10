<?php

declare(strict_types=1);

namespace App\Domain\Project\Support;

use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use Illuminate\Support\Facades\DB;

/**
 * Builds the permanent project identifier: GHA-WL-2026-0001.
 *
 * Country, type, year, sequence. Issued once and never reissued, even if
 * funding, donor or partner later change.
 *
 * Where no country is known yet, PEN is used as the prefix. The
 * identifier is reissued once only, when the country is first assigned.
 */
final class ProjectIdGenerator
{
    private const UNASSIGNED = 'PEN';

    public function generate(?Country $country = null, ?WellType $type = null, ?int $year = null): string
    {
        $year ??= now()->year;

        $countryCode = $country?->iso3
            ?? ($country !== null ? strtoupper($country->iso_code) : self::UNASSIGNED);

        $typeCode = strtoupper($type?->code ?? 'WL');

        $prefix = sprintf('%s-%s-%d-', $countryCode, $typeCode, $year);

        // Locked so two gifts arriving together cannot take the same
        // sequence number.
        return DB::transaction(function () use ($prefix) {
            $last = Project::where('project_id', 'like', $prefix.'%')
                ->lockForUpdate()
                ->orderByDesc('project_id')
                ->value('project_id');

            $next = $last === null ? 1 : ((int) substr($last, -4)) + 1;

            return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        });
    }
}
