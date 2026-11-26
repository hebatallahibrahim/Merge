<?php

namespace App\Crs\Filament\Resources\SavedReportTypes;

use App\Crs\Filament\Support\Actions\FormModalActions;
use App\Crs\Filament\Resources\SavedReportTypes\Pages\ManageSavedReportTypes;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Models\SavedReportType;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use UnitEnum;

class SavedReportTypeResource extends Resource
{




    protected static ?string $model = SavedReportType::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static UnitEnum|string|null $navigationGroup = 'MAIN';
    protected static ?string $navigationLabel = 'Ready Reports';



    protected static ?string $modelLabel = 'Ready Reports';

    // protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-bookmark-square';

    /*
     * Report tabs affect every user, so only report managers may change them (BUG-012).
     * Viewing = anyone with "view reports"; create/edit/delete = super_admin / admin.
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->can('ViewAny:SavedReportType') ?? false;
    }


    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->accessibleBy(auth()->user())
            ->with(['user.roles']);
        ;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Report Type Definition')
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->live(onBlur: true) // Listens for changes when the user clicks away from the field
                            ->afterStateUpdated(fn(Set $set, ?string $state) => $set('code', Str::slug($state)))
                            ->placeholder('e.g., Annual Report'),

                        TextInput::make('code')
                            ->required()
                            ->rule(function ($get, $record) {
                                return Rule::unique('saved_report_types', 'code')
                                    ->ignore($record?->id)
                                    ->where(function ($query) use ($get) {
                                        if ($get('is_global')) {
                                            return $query->where('is_global', true);
                                        }
                                        return $query->where('user_id', auth()->id())
                                            ->orWhere('is_global', true);
                                    });
                            })
                            ->helperText('Unique system identifier (auto-generated from name).')
                            ->placeholder('e.g., annual-report'),

                        Textarea::make('description')
                            ->columnSpanFull(),

                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true),

                        Toggle::make('is_global')
                            ->label('Global Report')
                            ->helperText('Make this report visible to all users in the system.')
                            ->visible(fn() => auth()->user()->hasRole('super_admin'))
                            ->default(false),
                    ])->columns(2),

                Section::make('Filter Configuration')
                    ->description('Select which filters are exposed when running this report type.')
                    ->schema([
                        CheckboxList::make('visible_filters')
                            ->label('Visible Filters')
                            ->options([
                                'project_code' => 'Program Code',
                                'report_title' => 'Report Title',
                                'country' => 'Country',
                                'year' => 'Year',
                                'donate_type' => 'Donate Type',
                                'category_id' => 'Main Category',
                                'office' => 'Office',
                                'status' => 'Status',
                                'project_type' => 'Project Type',
                                'donation_category_id' => 'Donation Category',
                            ])
                            ->columns(3)
                            ->required(),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('name'),
                TextEntry::make('code'),
                TextEntry::make('description')
                    ->placeholder('-')
                    ->columnSpanFull(),
                IconEntry::make('is_active')
                    ->boolean(),
                TextEntry::make('created_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('updated_at')
                    ->dateTime()
                    ->placeholder('-'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Report Type')
                    ->searchable()
                    ->sortable(),

                IconColumn::make('is_global')
                    ->label('Visibility')
                    ->alignCenter()
                    ->boolean()
                    ->trueIcon('heroicon-o-globe-alt')
                    ->falseIcon('heroicon-o-user')
                    ->trueColor('success')
                    ->falseColor('gray')
                    ->tooltip(fn($record) => $record->is_global ? 'Global Report' : 'Private Report'),
                // TextColumn::make('code')
                //     ->badge()
                //     ->alignCenter()
                //     ->color('gray'),

                // Added: Visibility indicator (Global vs. Private)

                // Added: Creator name
                TextColumn::make('user.name')
                    ->label('Created By')
                    ->placeholder('System')
                    ->sortable()
                    ->searchable(),

                // Separate Column: Creator Role
                TextColumn::make('user.roles.name')
                    ->label('User Role')
                    ->badge()
                    ->color('info')
                    ->formatStateUsing(fn($state) => ucwords(str_replace('_', ' ', $state)))
                    ->placeholder('—'),

                TextColumn::make('visible_filters')
                    ->label('Allowed Filters')
                    ->badge()
                    ->formatStateUsing(fn(string $state): string => str($state)->replace('_', ' ')->title())
                    ->placeholder('—')
                    ->wrap(),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),

                TextColumn::make('created_at')
                    ->label('Created')
                    ->date('d/m/Y'),
            ])
            ->actions([
                FormModalActions::forEdit(EditAction::make()),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSavedReportTypes::route('/'),
        ];
    }
}
