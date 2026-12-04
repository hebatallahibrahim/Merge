<?php

declare(strict_types=1);

namespace App\Filament\Resources\ReportPresets;

use App\Domain\Report\Models\ReportPreset;
use App\Domain\Report\Support\WellReport;
use App\Enums\StaffPermission;
use App\Filament\Pages\Reports\NewReport;
use App\Filament\Resources\ReportPresets\Pages\ManageReportPresets;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Ready reports (from the Baitulmaal CRS): a named report that names the
 * filters it needs, offered to everyone under "Generate New" or kept for
 * the person who made it. Drafts are made and opened from the report
 * page itself and are not listed here.
 */
class ReportPresetResource extends Resource
{
    protected static ?string $model = ReportPreset::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Ready Reports';

    protected static ?string $modelLabel = 'ready report';

    protected static ?string $slug = 'reports/ready';

    protected static bool $shouldRegisterNavigation = false;

    private static function may(StaffPermission $permission): bool
    {
        return auth()->user()?->hasStaffPermission($permission) ?? false;
    }

    public static function canViewAny(): bool
    {
        return self::may(StaffPermission::ViewReports);
    }

    public static function canCreate(): bool
    {
        return self::may(StaffPermission::ViewReports);
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof ReportPreset && $record->canBeChangedBy(auth()->user());
    }

    public static function canDelete(Model $record): bool
    {
        return self::canEdit($record);
    }

    /** Ready reports only; everyone's for those who manage reports. */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->where('kind', ReportPreset::READY);

        return self::may(StaffPermission::ManageReports) ? $query : $query->usableBy(auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(150),
            Toggle::make('is_active')->label('Offered Under "Generate New"')->default(true)->inline(false),
            Textarea::make('description')->rows(2)->columnSpanFull(),
            CheckboxList::make('visible_filters')
                ->label('Filters This Report Asks For')
                ->helperText('Each one must be filled in before the report runs. None ticked: every filter, all optional.')
                ->options(WellReport::filterLabels())
                ->columns(['default' => 2, 'md' => 3])
                ->columnSpanFull(),
            CheckboxList::make('columns')
                ->label('Columns')
                ->helperText('None ticked: every column.')
                ->options(array_map(fn (array $c): string => $c['label'], WellReport::columns()))
                ->bulkToggleable()
                ->columns(['default' => 2, 'md' => 4])
                ->columnSpanFull(),
            Toggle::make('is_global')
                ->label('For Everyone')
                ->helperText('Off: only you see it.')
                ->visible(fn (): bool => self::may(StaffPermission::ManageReports)),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->description(fn (ReportPreset $r): ?string => $r->description),
                TextColumn::make('visible_filters')
                    ->label('Asks For')
                    ->state(fn (ReportPreset $r): string => collect($r->visible_filters ?? [])
                        ->map(fn (string $k): ?string => WellReport::filterLabels()[$k] ?? null)
                        ->filter()
                        ->join(', ') ?: 'Any filters')
                    ->wrap(),
                IconColumn::make('is_global')->label('For Everyone')->boolean(),
                IconColumn::make('is_active')->label('Offered')->boolean(),
                TextColumn::make('user.name')->label('Made By')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('run')
                    ->label('Run')
                    ->icon('heroicon-o-play')
                    ->url(fn (ReportPreset $r): string => NewReport::getUrl(['preset' => $r->getKey()]))
                    ->visible(fn (ReportPreset $r): bool => $r->is_active),
                // Checked on the action itself: the resource's canEdit() is
                // not applied to actions on a ManageRecords table, and QA
                // found someone who only runs reports deleting a shared one.
                EditAction::make()
                    ->visible(fn (ReportPreset $r): bool => $r->canBeChangedBy(auth()->user()))
                    ->authorize(fn (ReportPreset $r): bool => $r->canBeChangedBy(auth()->user())),
                DeleteAction::make()
                    ->visible(fn (ReportPreset $r): bool => $r->canBeChangedBy(auth()->user()))
                    ->authorize(fn (ReportPreset $r): bool => $r->canBeChangedBy(auth()->user())),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return ['index' => ManageReportPresets::route('/')];
    }
}
