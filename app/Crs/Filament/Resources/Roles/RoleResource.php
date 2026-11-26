<?php

declare(strict_types=1);

namespace App\Crs\Filament\Resources\Roles;

use App\Crs\Filament\Resources\BaseResource;
use App\Crs\Filament\Resources\Roles\Pages\CreateRole;
use App\Crs\Filament\Resources\Roles\Pages\EditRole;
use App\Crs\Filament\Resources\Roles\Pages\ListRoles;
use App\Crs\Filament\Resources\Roles\Pages\ViewRole;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use BezhanSalleh\FilamentShield\Support\Utils;
use BezhanSalleh\FilamentShield\Traits\HasShieldFormComponents;
use BezhanSalleh\PluginEssentials\Concerns\Resource as Essentials;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use Override;
use UnitEnum;

class RoleResource extends BaseResource
{
    use Essentials\BelongsToParent;
    use Essentials\BelongsToTenant;
    use Essentials\HasGlobalSearch;
    use Essentials\HasLabels;
    // use Essentials\HasNavigation;
    use HasShieldFormComponents;
    use HasCustomBreadcrumbs;


    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Roles and Permissions';

    protected static ?string $navigationParentItem = 'System';

    protected static UnitEnum|string|null $navigationGroup = 'MENU SETTINGS';

    // Lower numbers appear higher up in the group list
    protected static ?int $navigationSort = 4;
    // public static function getPermissionTooltip(string $permission): string
    // {
    //     // Normalize permission keys (e.g. 'View Any' -> 'view_any')
    //     $key = Str::snake(str_replace(' ', '', $permission));

    //     return match ($key) {
    //         'ViewAny' => 'Allows viewing the main listing table and sidebar navigation item.',
    //         'view' => 'Displays the view action modal/page to inspect full record details.',
    //         'create' => 'Displays the creation button and form to add new records.',
    //         'update' => 'Displays the edit button and permits modifying existing records.',
    //         'delete' => 'Permits soft-deleting or removing a single record.',
    //         'delete_any' => 'Enables bulk selection and deletion of multiple records at once.',
    //         'restore' => 'Permits restoring a single soft-deleted record back to active status.',
    //         'restore_any' => 'Enables bulk restoration of soft-deleted records.',
    //         'force_delete' => 'Permits permanently purging a record from the database.',
    //         'force_delete_any' => 'Enables bulk permanent deletion of selected records.',
    //         'replicate' => 'Displays the action to duplicate an existing record into a new creation form.',
    //         'reorder' => 'Enables drag-and-drop table row reordering.',
    //         default => 'Grants specific system permission.',
    //     };
    // }

    // public static function getCheckboxListFormComponent(
    //     string $name,
    //     array $options,
    //     bool $searchable = false,
    //     int|array|null $columns = null,
    //     string|array|int|null $columnSpan = 'full'
    // ): Component {
    //     return CheckboxList::make($name)
    //         ->options($options)
    //         ->searchable($searchable)
    //         ->columns($columns ?? [
    //             'sm' => 2,
    //             'lg' => 3,
    //         ])
    //         ->columnSpan($columnSpan ?? 'full')
    //         ->descriptions(
    //             collect($options)
    //                 ->mapWithKeys(fn($label, $key) => [
    //                     $key => static::getPermissionTooltip((string) $key),
    //                 ])
    //                 ->toArray()
    //         );
    // }

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make()
                    ->schema([
                        Section::make()
                            ->schema([
                                TextInput::make('name')
                                    ->label(__('filament-shield::filament-shield.field.name'))
                                    ->unique(
                                        ignoreRecord: true, /** @phpstan-ignore-next-line */
                                        modifyRuleUsing: fn(Unique $rule): Unique => Utils::isTenancyEnabled() ? $rule->where(Utils::getTenantModelForeignKey(), Filament::getTenant()?->id) : $rule
                                    )
                                    ->required()
                                    ->maxLength(255),

                                TextInput::make('guard_name')
                                    ->label(__('filament-shield::filament-shield.field.guard_name'))
                                    ->default(Utils::getFilamentAuthGuard())
                                    ->nullable()
                                    ->maxLength(255),

                                Select::make(config('permission.column_names.team_foreign_key'))
                                    ->label(__('filament-shield::filament-shield.field.team'))
                                    ->placeholder(__('filament-shield::filament-shield.field.team.placeholder'))
                                    /** @phpstan-ignore-next-line */
                                    ->default(Filament::getTenant()?->id)
                                    ->options(fn(): array => in_array(Utils::getTenantModel(), [null, '', '0'], true) ? [] : Utils::getTenantModel()::pluck('name', 'id')->toArray())
                                    ->visible(fn(): bool => static::shield()->isCentralApp() && Utils::isTenancyEnabled())
                                    ->dehydrated(fn(): bool => static::shield()->isCentralApp() && Utils::isTenancyEnabled()),
                                static::getSelectAllFormComponent(),

                            ])
                            ->columns([
                                'sm' => 2,
                                'lg' => 3,
                            ])
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
                static::getShieldFormComponents(),
            ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->label(__('filament-shield::filament-shield.column.name'))
                    ->formatStateUsing(fn(string $state): string => Str::headline($state))
                    ->searchable(),
                TextColumn::make('guard_name')
                    ->badge()
                    ->color('warning')
                    ->label(__('filament-shield::filament-shield.column.guard_name')),
                TextColumn::make('team.name')
                    ->default('Global')
                    ->badge()
                    ->color(fn(mixed $state): string => str($state)->contains('Global') ? 'gray' : 'primary')
                    ->label(__('filament-shield::filament-shield.column.team'))
                    ->searchable()
                    ->visible(fn(): bool => static::shield()->isCentralApp() && Utils::isTenancyEnabled()),
                TextColumn::make('permissions_count')
                    ->badge()
                    ->label(__('filament-shield::filament-shield.column.permissions'))
                    ->counts('permissions')
                    ->color('primary'),
                TextColumn::make('updated_at')
                    ->label(__('filament-shield::filament-shield.column.updated_at'))
                    ->dateTime(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }

    #[Override]
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'view' => ViewRole::route('/{record}'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }

    #[Override]
    public static function getModel(): string
    {
        return Utils::getRoleModel();
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return Utils::getResourceSlug();
    }

    public static function getCluster(): ?string
    {
        return Utils::getResourceCluster();
    }

    public static function getEssentialsPlugin(): ?FilamentShieldPlugin
    {
        return FilamentShieldPlugin::get();
    }
}
