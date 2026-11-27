<?php

declare(strict_types=1);

namespace App\Platform\Wells;

use App\Crs\Models\Project as Programme;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Models\Project as Well;
use App\Domain\Project\States\Closed;
use App\Filament\Resources\Projects\ProjectResource as WellResource;
use App\Platform\Module;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What the CRS shows of a programme's wells (merge day 4, mockup screens 4 and 5).
 *
 * The wells are read live from the shared database and are read-only here:
 * stage and payments are changed in the wells module only (client decision,
 * 26 November 2026). The port script hooks these into the CRS programme
 * list, its window and its edit page; the rest lives here so a CRS sync
 * only has to keep those hooks.
 */
final class CrsProgrammeWells
{
    /** The "Wells" column on the programmes list: "4 wells · 1 done". */
    public static function column(): TextColumn
    {
        return TextColumn::make('wells_count')
            ->label('Wells')
            ->counts([
                'wells',
                'wells as wells_done_count' => fn (Builder $query) => $query->where('status', Closed::getMorphClass()),
            ])
            ->formatStateUsing(fn ($state, Programme $record): string => self::countLabel(
                (int) $state,
                (int) ($record->wells_done_count ?? 0),
            ))
            ->color(fn ($state): string => (int) $state > 0 ? 'info' : 'gray')
            ->size('xs')
            ->alignCenter()
            ->toggleable();
    }

    /** "Has wells": the programmes that paid for at least one well. */
    public static function filter(): Filter
    {
        return Filter::make('has_wells')
            ->label('Has wells')
            ->toggle()
            ->query(fn (Builder $query): Builder => $query->has('wells'));
    }

    /**
     * The read-only Wells section, for both the programme window (an
     * infolist) and the edit page (a form). Shown only for a programme
     * that has wells.
     */
    public static function section(): Section
    {
        return Section::make('Wells')
            ->description('Live from Water Wells and read-only here. Stage and payments are changed in Water Wells.')
            ->icon('heroicon-o-beaker')
            ->collapsible()
            ->columnSpanFull()
            ->visible(fn (?Programme $record): bool => $record !== null && $record->wells()->exists())
            ->schema([
                View::make('platform.crs-programme-wells')
                    ->viewData(fn (?Programme $record): array => $record === null ? [] : self::summary($record)),
            ]);
    }

    /**
     * @return array{
     *     wells: Collection<int, array{code: string, village: ?string, stage: string, stage_color: string, funding: string, updated: ?string, url: ?string}>,
     *     count: int,
     *     done: int,
     *     paid: float,
     * }
     */
    public static function summary(Programme $programme): array
    {
        $wells = $programme->wells()->orderBy('project_id')->get();
        $canOpenWells = auth()->user()?->canOpen(Module::Wells) ?? false;

        return [
            'wells' => $wells->map(fn (Well $well): array => [
                'code' => $well->project_id,
                'village' => $well->village,
                'stage' => $well->status->label(),
                'stage_color' => $well->status->color(),
                'funding' => $well->payment_status->label(),
                'updated' => $well->updated_at?->format('d M Y'),
                'url' => $canOpenWells ? WellResource::getUrl('view', ['record' => $well], panel: Module::Wells->value) : null,
            ]),
            'count' => $wells->count(),
            'done' => $wells->filter(fn (Well $well): bool => $well->status instanceof Closed)->count(),
            // Paid out to the partner across the programme's wells, so the CRS
            // never needs it typed in by hand.
            'paid' => (float) ProjectPayment::query()
                ->whereIn('project_id', $wells->modelKeys())
                ->where('direction', ProjectPayment::DIRECTION_OUT)
                ->sum('amount'),
        ];
    }

    public static function countLabel(int $count, int $done): string
    {
        if ($count === 0) {
            return '—';
        }

        $wells = $count === 1 ? '1 well' : "{$count} wells";

        return match (true) {
            $done === 0 => $wells,
            $done === $count => $count === 1 ? '1 well · done' : "{$wells} · all done",
            default => "{$wells} · {$done} done",
        };
    }
}
