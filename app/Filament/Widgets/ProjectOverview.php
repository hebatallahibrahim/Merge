<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Domain\Report\Support\WellReport;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;

/**
 * The four numbers Operations actually needs at a glance. Two of them
 * are queues: things waiting on a decision rather than totals.
 *
 * Each card carries a small chart of what lies behind its number (the
 * client asked on 28 November 2026 for the cards to read as an
 * infographic): how long gifts have waited for a country, the share of
 * open wells past the funding threshold, where the active wells are, and
 * wells completed year by year. Drawn on the server as plain SVG, so the
 * page loads no chart library.
 */
class ProjectOverview extends Widget
{
    protected string $view = 'filament.widgets.project-overview';

    protected static ?int $sort = 1;

    // Upper left of Welcome, the four cards in two rows (client, 28 Nov 2026).
    // Five of the Welcome page's twelve columns: WMS lays Welcome out in two
    // columns, so its span of 1 squeezed the cards into a twelfth here
    // (merge test copy, 29 November 2026).
    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 5];

    /** The stages an active well moves through, lightest to darkest. */
    private const STAGE_COLOURS = ['#fde68a', '#fcd34d', '#fbbf24', '#f59e0b', '#d97706', '#b45309', '#78350f'];

    /** Figures across every well, which are not a partner's to see. */
    public static function canView(): bool
    {
        return ! (auth()->user()?->isPartner() ?? false);
    }

    public function getViewData(): array
    {
        return [
            'awaiting' => $this->awaitingCountry(),
            'funded' => $this->funded(),
            'active' => $this->active(),
            'completed' => $this->completed(),
        ];
    }

    /** Gifts with no country yet, by how long they have waited. */
    private function awaitingCountry(): array
    {
        $dates = Project::whereNull('country_id')->pluck('created_at');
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
    private function funded(): array
    {
        $open = Project::whereNotNull('country_id')->whereNotIn('status', ['closed', 'cancelled']);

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
    private function active(): array
    {
        $byStage = Project::whereNotIn('status', ['closed', 'cancelled'])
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

    /** Wells closed, and how many in each of the last six years. */
    private function completed(): array
    {
        $years = range((int) now()->year - 5, (int) now()->year);

        $byYear = Project::where('status', 'closed')
            ->get(['closed_at', 'completed_at'])
            ->map(fn (Project $p): ?int => ($p->closed_at ?? $p->completed_at)
                ? (int) Carbon::parse($p->closed_at ?? $p->completed_at)->year
                : null)
            ->filter()
            ->countBy();

        $bars = collect($years)->map(fn (int $year): array => ['label' => (string) $year, 'value' => (int) ($byYear[$year] ?? 0)]);

        return [
            'count' => Project::where('status', 'closed')->count(),
            'thisYear' => (int) ($byYear[now()->year] ?? 0),
            'bars' => $bars->all(),
            'max' => max(1, (int) $bars->max('value')),
        ];
    }
}
