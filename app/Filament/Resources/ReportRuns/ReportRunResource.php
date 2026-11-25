<?php

declare(strict_types=1);

namespace App\Filament\Resources\ReportRuns;

use App\Domain\Report\Models\ReportRun;
use App\Domain\Report\Support\WellReport;
use App\Enums\StaffPermission;
use App\Filament\Pages\Reports\NewReport;
use App\Filament\Resources\ReportRuns\Pages\ManageReportRuns;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Reports history (from the Baitulmaal CRS): every report run, with what
 * was asked for and how many wells it found. A log, so nothing here is
 * changed or deleted. Each person sees the reports they ran; whoever
 * manages reports sees everyone's.
 */
class ReportRunResource extends Resource
{
    protected static ?string $model = ReportRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $navigationLabel = 'Reports history';

    protected static ?string $modelLabel = 'report run';

    protected static ?string $slug = 'reports/history';

    protected static bool $shouldRegisterNavigation = false;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasStaffPermission(StaffPermission::ViewReports) ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        return auth()->user()?->hasStaffPermission(StaffPermission::ManageReports)
            ? $query
            : $query->where('user_id', auth()->id());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable(),
                TextColumn::make('filters')
                    ->label('Filters')
                    ->state(fn (ReportRun $r): string => collect($r->filters ?? [])
                        ->map(fn ($value, string $key): string => (WellReport::filterLabels()[$key] ?? $key).': '.self::filterValue($key, $value))
                        ->join(' · ') ?: 'All wells')
                    ->wrap(),
                TextColumn::make('columns')->label('Columns')->state(fn (ReportRun $r): int => count($r->columns ?? [])),
                TextColumn::make('results_count')->label('Wells found')->numeric(),
                TextColumn::make('user.name')->label('Run by')->placeholder('—'),
                TextColumn::make('created_at')->label('Run on')->dateTime('d M Y H:i')->sortable(),
            ])
            ->recordActions([
                Action::make('runAgain')
                    ->label('Run again')
                    ->icon('heroicon-o-arrow-path')
                    ->url(fn (ReportRun $r): string => NewReport::getUrl(['run' => $r->getKey()])),
            ])
            ->defaultSort('created_at', 'desc');
    }

    /** A filter's value as people read it: the country's name, not its id. */
    private static function filterValue(string $key, mixed $value): string
    {
        $options = WellReport::filters()[$key]['options'] ?? null;

        return $options === null ? (string) $value : (string) ($options()[$value] ?? $value);
    }

    public static function getPages(): array
    {
        return ['index' => ManageReportRuns::route('/')];
    }
}
