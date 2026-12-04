<?php

namespace App\Crs\Filament\Pages;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Exports\DashboardPdf;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Filament\Widgets\Dashboard\BeneficiariesGrowthWidget;
use App\Crs\Filament\Widgets\Dashboard\CashByCategoryWidget;
use App\Crs\Filament\Widgets\Dashboard\CashFundsGrowthWidget;
use App\Crs\Filament\Widgets\Dashboard\CategoryBreakdownWidget;
use App\Crs\Filament\Widgets\Dashboard\ComplianceAlertsWidget;
use App\Crs\Filament\Widgets\Dashboard\CostPerPersonWidget;
use App\Crs\Filament\Widgets\Dashboard\FinancialSummaryByTypeWidget;
use App\Crs\Filament\Widgets\Dashboard\InKindGrowthWidget;
use App\Crs\Filament\Widgets\Dashboard\KeyFiguresWidget;
use App\Crs\Filament\Widgets\Dashboard\ProgramFinancialKpiWidget;
use App\Crs\Filament\Widgets\Dashboard\ProgramImpactKpiWidget;
use App\Crs\Filament\Widgets\Dashboard\ProgramMapWidget;
use App\Crs\Filament\Widgets\Dashboard\ProgramStatusChartWidget;
use App\Crs\Filament\Widgets\Dashboard\ProgramStatusKpiWidget;
use App\Crs\Filament\Widgets\Dashboard\RecentProgramsWidget;
use App\Crs\Filament\Widgets\Dashboard\SectorOverviewWidget;
use App\Crs\Filament\Widgets\Dashboard\TotalAidGrowthWidget;
use App\Crs\Services\DashboardMetricsService;
use App\Crs\Support\DashboardFilters;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;
    use HasCustomBreadcrumbs;
    protected string $view = 'crs.filament.pages.dashboard';
    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-home';
    // protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-hand-raised';


    protected static UnitEnum|string|null $navigationGroup = 'MAIN';
    protected static ?int $navigationSort = -1;
    protected static bool $shouldRegisterNavigation = true;

    // 1. Changes the name in the sidebar navigation menu
    protected static ?string $navigationLabel = 'Dashboard';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:Dashboard') ?? false;
    }

    public function getTitle(): string|Htmlable
    {
        return 'Dashboard';
    }


    // public function getSubheading(): Htmlable|string|null
    // {
    //     return 'Under construction...';
    // }

    public function getBreadcrumb(): ?string
    {
        return 'Dashboard';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadDashboardPdf')
                ->label('Download PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->view('crs.filament.components.dashboard-pdf-button')
                ->action(fn (array $arguments, DashboardPdf $pdf) => $pdf->download(
                    $this->filters ?? [],
                    is_string($arguments['fund'] ?? null) ? $arguments['fund'] : 'all',
                )),
        ];
    }

    public function getWidgets(): array
    {
        return [
                // ComplianceAlertsWidget::class,
                // FinancialSummaryByTypeWidget::class,
                // RecentProgramsWidget::class,
                // CategoryBreakdownWidget::class,
                // ProgramFinancialKpiWidget::class,
                // ProgramStatusKpiWidget::class,
                // ProgramImpactKpiWidget::class,

            KeyFiguresWidget::class,

            \App\Platform\Wells\WellsPipelineWidget::class,

            BeneficiariesGrowthWidget::class,
            CashFundsGrowthWidget::class,
            InKindGrowthWidget::class,

            ProgramStatusChartWidget::class,
            TotalAidGrowthWidget::class,
            CostPerPersonWidget::class,

            SectorOverviewWidget::class,

            ProgramMapWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 3];
    }


    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->getWidgetsContentComponent()]);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->columns(['md' => 2, 'lg' => 4, 'xl' => 4, '2xl' => 4])->components($this->filterFields());
    }

    /** @return list<Select> */
    private function filterFields(): array
    {
        $metrics = app(DashboardMetricsService::class);

        return [
            Select::make('year')
                ->label('Year')
                ->hintIcon('heroicon-m-information-circle', tooltip: 'Uses the project start date')
                ->options(fn (): array => $metrics->yearOptions())
                ->placeholder('All years')
                ->prefixIcon('heroicon-m-calendar-days')
                ->native(false),

            Select::make('country')
                ->label('Country')
                ->options(fn (): array => collect($metrics->countryOptions())
                    ->map(fn (string $name, string $code): string => $name === $code ? $name : "{$name} ({$code})")
                    ->all())
                ->placeholder('All countries')
                ->prefixIcon('heroicon-m-globe-alt')
                ->searchable()
                ->native(false),

            Select::make('category')
                ->label('Sector')
                ->options(fn (): array => $metrics->categoryOptions())
                ->placeholder('All sectors')
                ->prefixIcon('heroicon-m-squares-2x2')
                ->searchable()
                ->native(false),

            Select::make('status')
                ->label('Phase')
                ->options(ProjectStatus::selectableOptions())
                ->placeholder('All phases')
                ->prefixIcon('heroicon-m-flag')
                ->native(false),
        ];
    }

    public function activeFilters(): DashboardFilters
    {
        return DashboardFilters::fromArray($this->filters ?? []);
    }

    public function persistsFiltersInSession(): bool
    {
        return false;
    }

    public function getSubheading(): ?string
    {
        $f = $this->activeFilters();

        if (!$f->isActive()) {
            return 'All projects · all years';
        }

        $metrics = app(DashboardMetricsService::class);

        return 'Showing ' . collect([
            $f->year ? (string) $f->year : null,
            $f->category ? ($metrics->categoryOptions()[$f->category] ?? null) : null,
            $f->country ? ($metrics->countryOptions()[$f->country] ?? $f->country) : null,
            $f->status?->getLabel(),
        ])->filter()->implode(' · ');
    }

    public function resetDashboardFilters(): void
    {
        $this->getFiltersForm()->fill();
    }

    public function mobileFiltersAction(): Action
    {
        return Action::make('mobileFilters')
            ->label('Filters')
            ->badge(function (): ?string {
                $count = $this->activeFilters()->count();

                return $count ? (string) $count : null;
            })
            ->badgeColor('primary')
            ->extraAttributes(function (): array {
                $count = $this->activeFilters()->count();

                return [
                    'class' => 'dashboard-mobile-filter-button',
                    'aria-label' => $count ? "Filters, {$count} active" : 'Filters',
                ];
            })
            ->icon('heroicon-m-funnel')
            ->color('gray')
            ->slideOver()
            ->modalWidth('sm')
            ->modalHeading('Dashboard filters')
            ->modalSubmitActionLabel('Apply')
            ->stickyModalFooter()
            ->fillForm(fn (): array => $this->filters ?? [])
            ->schema(fn (): array => $this->filterFields())
            ->extraModalFooterActions(fn (Action $action): array => $this->activeFilters()->isActive()
                ? [$action->makeModalSubmitAction('reset', ['reset' => true])->label('Reset filters')->color('gray')]
                : [])
            ->action(function (array $data, array $arguments): void {
                if ($arguments['reset'] ?? false) {
                    $this->resetDashboardFilters();

                    return;
                }

                $this->getFiltersForm()->fill($data);
            });
    }
}
