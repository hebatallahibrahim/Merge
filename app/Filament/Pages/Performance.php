<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\WellType;
use App\Domain\Report\Support\KpiExport;
use App\Domain\Report\Support\ProjectKpis;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The client's nine KPIs and the management action queues (workbook of
 * 19 November 2026, "Master Record & KPI Definitions" and "Dashboard &
 * management action queues"), for a period and filtered by country,
 * partner, well type or owner.
 */
class Performance extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationLabel = 'Performance';

    protected static ?string $title = 'Performance and action queues';

    // After Waiting List (client's menu order, 28 November 2026).
    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.performance';

    /** @var array<string, mixed> */
    public array $filters = [];

    /** Figures across every well: the charity's own staff only. */
    public static function canAccess(): bool
    {
        return ! (auth()->user()?->isPartner() ?? true);
    }

    public function mount(): void
    {
        $this->form->fill([
            'from' => today()->subYear()->toDateString(),
            'to' => today()->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns(['default' => 1, 'md' => 3, 'xl' => 6])
            ->components([
                DatePicker::make('from')->label('From')->live(),
                DatePicker::make('to')->label('To')->live(),
                Select::make('country_id')->label('Country')->options(fn (): array => Country::orderBy('name')->pluck('name', 'id')->all())->placeholder('All')->live(),
                Select::make('implementer_id')->label('Partner')->options(fn (): array => Implementer::orderBy('name')->pluck('name', 'id')->all())->placeholder('All')->searchable()->live(),
                Select::make('well_type_id')->label('Well type')->options(fn (): array => WellType::orderBy('name')->pluck('name', 'id')->all())->placeholder('All')->live(),
                Select::make('owner_id')->label('Owner')->options(fn (): array => User::orderBy('name')->get()
                    ->filter(fn (User $u): bool => $u->role !== null && ! $u->role->isReadOnly())
                    ->pluck('name', 'id')->all())->placeholder('All')->searchable()->live(),
            ]);
    }

    public function kpis(): ProjectKpis
    {
        return new ProjectKpis(array_filter($this->filters, fn ($v) => filled($v)));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export to Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn (): StreamedResponse => KpiExport::download($this->kpis())),
        ];
    }
}
