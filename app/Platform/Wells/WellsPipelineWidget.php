<?php

declare(strict_types=1);

namespace App\Platform\Wells;

use App\Domain\Project\Models\Project as Well;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use App\Domain\Report\Support\WellReport;
use App\Filament\Resources\Projects\ProjectResource as WellResource;
use App\Models\User;
use App\Platform\Module;
use Filament\Widgets\Widget;

/**
 * "Wells pipeline" on the CRS dashboard (merge mockup, screen 3): how many
 * wells stand at each stage, each count opening the wells list filtered to
 * that stage. Read-only like every wells view in the CRS (client decision,
 * 26 November 2026). The port script adds it to the CRS dashboard, so a
 * CRS sync only has to keep that one line.
 */
class WellsPipelineWidget extends Widget
{
    protected static bool $isDiscovered = false;

    // A handful of counts, so drawn with the page. Lazy loading also broke
    // the CRS dashboard: its loading placeholder fails there.
    protected static bool $isLazy = false;

    protected string $view = 'platform.wells-pipeline';

    protected int|string|array $columnSpan = 'full';

    /** Anyone on the CRS dashboard; the links only for those who open wells. */
    public static function canView(): bool
    {
        return auth()->user() instanceof User;
    }

    protected function getViewData(): array
    {
        $user = auth()->user();
        $canOpenWells = $user instanceof User && $user->canOpen(Module::Wells);

        $byStage = Well::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $closed = Closed::getMorphClass();
        $cancelled = Cancelled::getMorphClass();

        $stages = collect(WellReport::stages())
            ->except([$closed, $cancelled])
            ->map(fn (string $label, string $stage): array => [
                'label' => $label,
                'count' => (int) ($byStage[$stage] ?? 0),
                'url' => $canOpenWells ? self::listUrl($stage) : null,
            ])
            ->values();

        return [
            'stages' => $stages->all(),
            'open' => $stages->sum('count'),
            'max' => max(1, (int) $stages->max('count')),
            'closed' => (int) ($byStage[$closed] ?? 0),
            'closedUrl' => $canOpenWells ? self::listUrl($closed) : null,
            'linked' => Well::query()->whereNotNull('crs_project_id')->count(),
            'listUrl' => $canOpenWells ? WellResource::getUrl('index', panel: Module::Wells->value) : null,
        ];
    }

    /** The wells list with only this stage ticked in its Stage filter. */
    private static function listUrl(string $stage): string
    {
        return WellResource::getUrl('index', ['filters' => ['status' => ['values' => [$stage]]]], panel: Module::Wells->value);
    }
}
