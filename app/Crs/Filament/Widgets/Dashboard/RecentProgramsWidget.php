<?php

namespace App\Crs\Filament\Widgets\Dashboard;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Filament\Pages\ProgramDashboard;
use App\Crs\Filament\Resources\ProjectResource;
use App\Crs\Helpers\CountryHelper;
use App\Crs\Models\Project;
use App\Crs\Services\DashboardMetricsService;
use App\Crs\Support\ReadsDashboardFilters;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use SebastianBergmann\Type\FalseType;

class RecentProgramsWidget extends TableWidget
{
    use ReadsDashboardFilters;
    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 2];

    public static function canView(): bool
    {
        return auth()->user()?->can('ViewAny:Project') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Recently updated programs')
            ->query(fn(): Builder => app(DashboardMetricsService::class)
                ->applyFilters(Project::query()->notDraft(), $this->dashboardFilters())
                ->orderByDesc('updated_at')
                ->limit(10))
            // ->defaultPaginationPageOption(5)
            ->paginated(false)
            ->columns([
                TextColumn::make('project_code')
                    ->label('Code')
                    ->placeholder('—')
                    ->fontFamily('mono')
                    ->size('xs'),

                TextColumn::make('title')
                    ->label('Program')
                    ->limit(32)
                    ->size('xs'),

                TextColumn::make('country')
                    ->formatStateUsing(fn($state) => $state ? CountryHelper::counterName($state) : '—')
                    ->size('xs'),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(function ($state): string {
                        $value = $state instanceof ProjectStatus ? $state->value : (string) $state;

                        return str($value)->replace('_', ' ')->title()->toString();
                    })
                    ->color(function ($state): string {
                        $value = $state instanceof ProjectStatus ? $state->value : (string) $state;

                        return match ($value) {
                            ProjectStatus::Completed->value => 'success',
                            ProjectStatus::Ongoing->value => 'primary',
                            ProjectStatus::PreApproval->value, ProjectStatus::Planned->value, ProjectStatus::HoldBlocked->value => 'warning',
                            ProjectStatus::Closed->value => 'danger',
                            default => 'gray',
                        };
                    }),

                TextColumn::make('updated_at')
                    ->label('Updated')
                    ->since()
                    ->size('xs'),
            ])
            ->recordUrl(fn(Project $record): string => ProjectResource::getUrl('index', ['openProgram' => $record->id]))
            ->openRecordUrlInNewTab()
            ->emptyStateHeading('No programs yet');
    }
}