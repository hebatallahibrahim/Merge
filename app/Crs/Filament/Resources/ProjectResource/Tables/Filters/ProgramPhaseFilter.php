<?php

namespace App\Crs\Filament\Resources\ProjectResource\Tables\Filters;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Enums\ProjectSubPhase;
use Filament\Forms\Components\ViewField;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

class ProgramPhaseFilter extends Filter
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->schema([
            ProgramFilterSection::make('Phase and Sub-phase')
                ->selectionCount('selections')
                ->schema([
                    ViewField::make('selections')
                        ->label('Phase and Sub-phase')
                        ->hiddenLabel()
                        ->default([])
                        ->view('crs.filament.components.program-phase-filter'),
                ]),
        ])
            ->query(static function (Builder $query, array $data): Builder {
                $groups = self::selectedGroups($data);

                if ($groups === []) {
                    return $query;
                }

                return $query->where(function (Builder $query) use ($groups): void {
                    foreach ($groups as $phase => $subPhases) {
                        $query->orWhere(function (Builder $query) use ($phase, $subPhases): void {
                            $query->where('status', $phase);

                            if ($subPhases !== []) {
                                $query->whereIn('sub_phase', array_keys($subPhases));
                            }
                        });
                    }
                });
            })
            ->indicateUsing(static function (array $data): array {
                $labels = [];
                $phases = ProjectStatus::selectableOptions();

                foreach (self::selectedGroups($data) as $phase => $subPhases) {
                    $labels[] = $subPhases === []
                        ? $phases[$phase]
                        : $phases[$phase] . ' (' . implode(', ', $subPhases) . ')';
                }

                return $labels === [] ? [] : ['Phase: ' . implode('; ', $labels)];
            });
    }

    /**
     * @return array<string, array<string, string>> An empty sub-phase list selects the entire phase.
     */
    private static function selectedGroups(array $data): array
    {
        $selections = array_filter((array) ($data['selections'] ?? []), 'is_string');
        $selected = array_fill_keys($selections, true);
        $groups = [];

        foreach (array_keys(ProjectStatus::selectableOptions()) as $phase) {
            if (isset($selected[$phase])) {
                $groups[$phase] = [];

                continue;
            }

            $subPhases = array_intersect_key(ProjectSubPhase::optionsFor($phase), $selected);

            if ($subPhases !== []) {
                $groups[$phase] = $subPhases;
            }
        }

        return $groups;
    }
}
