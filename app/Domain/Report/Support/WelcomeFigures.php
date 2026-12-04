<?php

declare(strict_types=1);

namespace App\Domain\Report\Support;

use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The figures behind the four Welcome cards and the wells map, for the
 * wells the page's filters pick. Shared by the page and its PDF, so the
 * two never disagree.
 */
final class WelcomeFigures
{
    /** The stages an active well moves through, lightest to darkest. */
    private const STAGE_COLOURS = ['#fde68a', '#fcd34d', '#fbbf24', '#f59e0b', '#d97706', '#b45309', '#78350f'];

    /** @param  array<string, mixed>|null  $filters */
    public function __construct(private readonly ?array $filters = null) {}

    /** @return Builder<Project> */
    private function wells(): Builder
    {
        return DashboardFilters::apply(Project::query(), $this->filters);
    }

    /** Gifts with no country yet, by how long they have waited. */
    public function awaitingCountry(): array
    {
        $dates = $this->wells()->whereNull('country_id')->pluck('created_at');
        $days = $dates->map(fn ($at): int => $at ? (int) Carbon::parse($at)->diffInDays(now()) : 0);

        return [
            'count' => $dates->count(),
            'oldest' => $days->max(),
            'segments' => [
                ['label' => 'Under a week', 'value' => $days->filter(fn (int $d): bool => $d < 7)->count(), 'colour' => '#86efac'],
                ['label' => '1 to 4 weeks', 'value' => $days->filter(fn (int $d): bool => $d >= 7 && $d <= 30)->count(), 'colour' => '#fbbf24'],
                ['label' => 'Over a month', 'value' => $days->filter(fn (int $d): bool => $d > 30)->count(), 'colour' => '#f87171'],
            ],
        ];
    }

    /**
     * Open wells past the funding threshold, out of the open wells that
     * have a country. Closed wells keep their funding status, and
     * counting the 693 closed ones once made this read 696.
     */
    public function funded(): array
    {
        $open = $this->wells()->whereNotNull('country_id')->whereNotIn('status', ['closed', 'cancelled']);

        $ready = (clone $open)->whereIn('payment_status', [
            PaymentStatus::ReadyForExecution->value,
            PaymentStatus::FullyFunded->value,
        ])->count();

        $total = $open->count();

        return [
            'count' => $ready,
            'of' => $total,
            'percent' => $total > 0 ? (int) round($ready / $total * 100) : 0,
        ];
    }

    /** Wells not yet closed or cancelled, by stage, in the order they move. */
    public function active(): array
    {
        $byStage = $this->wells()->whereNotIn('status', ['closed', 'cancelled'])
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $stages = collect(WellReport::stages())
            ->except(['closed', 'cancelled'])
            ->map(fn (string $label, string $stage): array => ['label' => $label, 'value' => (int) ($byStage[$stage] ?? 0)])
            ->values()
            ->map(fn (array $segment, int $i): array => [...$segment, 'colour' => self::STAGE_COLOURS[$i] ?? '#a8a29e']);

        return [
            'count' => (int) $byStage->sum(),
            'segments' => $stages->all(),
        ];
    }

    /**
     * Wells closed, and how many in each of the last six years. An
     * imported well has no closing date, so it counts in its Project ID's
     * year, as it does in the year filter.
     */
    public function completed(): array
    {
        $years = range((int) now()->year - 5, (int) now()->year);

        $byYear = $this->wells()->where('status', 'closed')
            ->get(['project_id', 'entry_source', 'created_at', 'closed_at', 'completed_at'])
            ->map(fn (Project $p): ?int => ($p->closed_at ?? $p->completed_at)
                ? (int) Carbon::parse($p->closed_at ?? $p->completed_at)->year
                : ($p->entry_source === 'imported' ? DashboardFilters::yearOf($p) : null))
            ->filter()
            ->countBy();

        $bars = collect($years)->map(fn (int $year): array => ['label' => (string) $year, 'value' => (int) ($byYear[$year] ?? 0)]);

        return [
            'count' => $this->wells()->where('status', 'closed')->count(),
            'thisYear' => (int) ($byYear[now()->year] ?? 0),
            'bars' => $bars->all(),
            'max' => max(1, (int) $bars->max('value')),
        ];
    }

    /**
     * Wells per country, for the map: where each country sits, and how
     * many wells, open and closed, it has.
     *
     * @return list<array{name: string, iso: string, lat: ?float, lng: ?float, wells: int, open: int, closed: int}>
     */
    public function byCountry(): array
    {
        return $this->wells()->whereNotNull('projects.country_id')
            ->join('countries', 'countries.id', '=', 'projects.country_id')
            ->selectRaw("countries.name as name, countries.iso_code as iso, count(*) as wells, sum(case when projects.status = 'closed' then 1 else 0 end) as closed")
            ->groupBy('countries.name', 'countries.iso_code')
            ->orderByDesc('wells')
            ->get()
            ->map(function ($row): array {
                [$lat, $lng] = CountryCentroids::of((string) $row->iso) ?? [null, null];

                return [
                    'name' => (string) $row->name, 'iso' => (string) $row->iso, 'lat' => $lat, 'lng' => $lng,
                    'wells' => (int) $row->wells, 'closed' => (int) $row->closed, 'open' => (int) $row->wells - (int) $row->closed,
                ];
            })
            ->all();
    }
}
