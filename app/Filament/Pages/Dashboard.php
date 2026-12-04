<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\WellType;
use App\Domain\Report\Support\DashboardFilters;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;

/**
 * The home page, called Welcome rather than Dashboard at the client's
 * request of 10 November 2026. The title also names the sidebar link.
 *
 * Filters, a wells map and a PDF, as the CRS dashboard has them (client,
 * 3 December 2026). The filters narrow every card but the notifications,
 * which are the user's own.
 */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Welcome';

    /** Figures across every well, which are not a partner's to see. */
    private static function forStaff(): bool
    {
        return ! (auth()->user()?->isPartner() ?? true);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
            // A partner sees none of the figures the filters narrow.
            ->components(! self::forStaff() ? [] : [
                Select::make('year')->label('Year')->options(DashboardFilters::yearOptions())->placeholder('All years')
                    ->helperText('Year the well was recorded; for imported wells, the year in the Project ID.'),
                Select::make('country_id')->label('Country')->placeholder('All countries')->searchable()
                    ->options(fn (): array => Country::orderBy('name')->pluck('name', 'id')->all()),
                Select::make('implementer_id')->label('Partner')->placeholder('All partners')->searchable()
                    ->options(fn (): array => Implementer::orderBy('name')->pluck('name', 'id')->all()),
                Select::make('well_type_id')->label('Well Type')->placeholder('All types')
                    ->options(fn (): array => WellType::orderBy('name')->pluck('name', 'id')->all()),
            ]);
    }

    public function getSubheading(): ?string
    {
        return self::forStaff() ? DashboardFilters::describe($this->filters) : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadPdf')
                ->label('Download PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->visible(self::forStaff())
                ->url(fn (): string => route('welcome.print', DashboardFilters::clean($this->filters)), shouldOpenInNewTab: true),
        ];
    }
}
