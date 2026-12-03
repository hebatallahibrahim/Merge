<?php

declare(strict_types=1);

namespace App\Domain\Report\Support;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Welcome page's filters: year, country, partner and well type,
 * as the CRS dashboard has them (client, 3 December 2026). Every card on
 * the page, its map and its PDF read the same wells through apply().
 */
final class DashboardFilters
{
    public const KEYS = ['year', 'country_id', 'implementer_id', 'well_type_id'];

    /**
     * @param  Builder<Project>  $query
     * @param  array<string, mixed>|null  $filters
     * @return Builder<Project>
     */
    public static function apply(Builder $query, ?array $filters): Builder
    {
        $filters ??= [];

        return $query
            ->when($filters['year'] ?? null, fn (Builder $q, $year) => self::year($q, (int) $year))
            ->when($filters['country_id'] ?? null, fn (Builder $q, $id) => $q->where('projects.country_id', $id))
            ->when($filters['implementer_id'] ?? null, fn (Builder $q, $id) => $q->where('projects.implementer_id', $id))
            ->when($filters['well_type_id'] ?? null, fn (Builder $q, $id) => $q->where('projects.well_type_id', $id));
    }

    /**
     * The year a well belongs to. Imported wells were all recorded on the
     * import day, so their year is the one in their Project ID
     * (P-IH-WSH-2024-00002); every other well's is the day it was recorded.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public static function year(Builder $query, int $year): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $imported) => $imported->where('projects.entry_source', 'imported')
                ->where('projects.project_id', 'like', "%-{$year}-%"))
            ->orWhere(fn (Builder $recorded) => $recorded->where('projects.entry_source', '!=', 'imported')
                ->whereYear('projects.created_at', $year)));
    }

    /** The same rule for one well already loaded. */
    public static function yearOf(Project $project): ?int
    {
        if ($project->entry_source === 'imported') {
            return preg_match('/-(20\d{2})-/', (string) $project->project_id, $m) ? (int) $m[1] : null;
        }

        return $project->created_at?->year;
    }

    /** @return array<int, string> */
    public static function yearOptions(): array
    {
        return collect(range((int) date('Y'), 2015))->mapWithKeys(fn (int $y): array => [$y => (string) $y])->all();
    }

    /**
     * "2024 · Pakistan", or "All wells · all years".
     *
     * @param  array<string, mixed>|null  $filters
     */
    public static function describe(?array $filters): string
    {
        $parts = array_filter([
            filled($filters['year'] ?? null) ? (string) $filters['year'] : null,
            filled($filters['country_id'] ?? null) ? Country::whereKey($filters['country_id'])->value('name') : null,
            filled($filters['implementer_id'] ?? null) ? Implementer::whereKey($filters['implementer_id'])->value('name') : null,
            filled($filters['well_type_id'] ?? null) ? WellType::whereKey($filters['well_type_id'])->value('name') : null,
        ]);

        return $parts === [] ? 'All wells · all years' : implode(' · ', $parts);
    }

    /**
     * Only the known keys, with empty ones dropped: what a URL may carry.
     *
     * @param  array<string, mixed>|null  $filters
     * @return array<string, scalar>
     */
    public static function clean(?array $filters): array
    {
        return collect($filters ?? [])->only(self::KEYS)->filter(fn ($v): bool => filled($v) && is_scalar($v))->all();
    }
}
