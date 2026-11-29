<?php

declare(strict_types=1);

namespace App\Platform\Activity;

use App\Crs\Filament\Resources\ProjectResource as ProgrammeResource;
use App\Crs\Models\Project as Programme;
use App\Domain\Project\Models\ProjectStatusHistory;
use App\Domain\Report\Support\WellReport;
use App\Filament\Resources\Projects\ProjectResource as WellResource;
use App\Models\User;
use App\Platform\Module;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * The launcher's "Latest activity" (merge mockup): what last happened in
 * either module, newest first. From the CRS, programmes created, changed,
 * deleted or restored (its activity log); from the wells, stage moves
 * (each well's stage history). Sign-ins and account changes stay out: they
 * are the CRS activity log's business, behind its own permission.
 */
final readonly class LatestActivity
{
    /**
     * @return list<array{at: Carbon, module: Module, text: string, by: ?string, url: ?string}>
     */
    public function for(User $user, int $limit = 10): array
    {
        $items = collect();

        if ($user->canOpen(Module::Wells) && ! $user->isPartner()) {
            $items = $items->merge($this->wellStages($limit));
        }

        if ($user->canOpen(Module::Crs) && $user->can('ViewAny:Project')) {
            $items = $items->merge($this->programmeChanges($user, $limit));
        }

        return $items->sortByDesc(fn (array $item): int => $item['at']->getTimestamp())->take($limit)->values()->all();
    }

    private function wellStages(int $limit): Collection
    {
        $stages = WellReport::stages();

        return ProjectStatusHistory::query()
            ->with(['project:id,project_id', 'changedBy:id,name'])
            ->latest('changed_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->filter(fn (ProjectStatusHistory $row): bool => $row->project !== null)
            ->map(fn (ProjectStatusHistory $row): array => [
                'at' => Carbon::parse($row->changed_at),
                'module' => Module::Wells,
                'text' => $row->project->project_id.' moved to '.($stages[$row->to_status] ?? Str::headline((string) $row->to_status)),
                'by' => $row->changedBy?->name,
                'url' => WellResource::getUrl('view', ['record' => $row->project], panel: Module::Wells->value),
            ]);
    }

    private function programmeChanges(User $user, int $limit): Collection
    {
        $entries = Activity::query()
            ->where('subject_type', (new Programme)->getMorphClass())
            ->whereIn('event', ['created', 'updated', 'deleted', 'restored'])
            ->with('causer')
            ->latest('id')
            ->limit($limit)
            ->get();

        $programmes = Programme::withTrashed()->whereIn('id', $entries->pluck('subject_id'))->get()->keyBy('id');

        return $entries->map(function (Activity $entry) use ($programmes, $user): array {
            $programme = $programmes->get($entry->subject_id);
            $name = $programme?->project_code ?? ($programme ? Str::limit((string) $programme->title, 50) : 'A programme');
            $open = $programme !== null && ! $programme->trashed() && $user->can('update', $programme);

            return [
                'at' => Carbon::parse($entry->created_at),
                'module' => Module::Crs,
                'text' => $name.' '.$entry->event,
                'by' => $entry->causer?->name,
                'url' => $open ? ProgrammeResource::getUrl('edit', ['record' => $programme], panel: Module::Crs->value) : null,
            ];
        });
    }
}
