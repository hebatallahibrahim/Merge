<?php

namespace App\Crs\Filament\Resources;

use App\Crs\Filament\Support\Actions\FormModalActions;
use App\Crs\Filament\Resources\BeneficiaryTypeResource\Pages;
use App\Crs\Filament\Resources\BeneficiaryTypeResource\Pages\CreateBeneficiaryType;
use App\Crs\Filament\Resources\BeneficiaryTypeResource\Pages\EditBeneficiaryType;
use App\Crs\Filament\Resources\BeneficiaryTypeResource\Pages\ListBeneficiaryTypes;
use App\Crs\Models\BeneficiaryType;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Filament\Tables\Columns\Layout\Split;

class BeneficiaryTypeResource extends BaseResource
{
    protected static ?int $navigationSort = 4;

    protected static ?string $model = BeneficiaryType::class;

    protected static ?string $navigationParentItem = 'Program Settings';

    // protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-identification';

    // protected static BackedEnum|string|null $activeNavigationIcon = 'heroicon-s-identification';

    // public static function shouldRegisterNavigation(): bool
    // {
    //     return auth()->user()?->hasAnyRole(['super_admin', 'admin',]);
    // }
    public static function canAccess(): bool
    {
        return auth()->user()?->can('ViewAny:BeneficiaryType') ?? false;
    }
    // public static function canViewAny(): bool
    // {
    //     return auth()->user()?->hasAnyRole(['super_admin', 'admin']);
    // }

    // public static function canEdit(Model $record): bool
    // {
    //     return auth()->user()?->hasAnyRole(['super_admin', 'admin']);
    // }

    // public static function canDelete(Model $record): bool
    // {
    //     return auth()->user()?->hasAnyRole(['super_admin', 'admin']);
    // }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(100),
                // Forms\Components\TextInput::make('tenant_id')
                //     ->numeric()
                //     ->default(null),
            ])
            ->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->paginated([12, 24, 36, 48])
            ->defaultPaginationPageOption(24)
            ->contentGrid([
                'sm' => 1,
                'md' => 2,
                'lg' => 3,
                'xl' => 4,
            ])
            ->columns([
                Split::make([
                    TextColumn::make('name')
                        ->weight('bold')
                        ->tooltip(fn(string $state): string => $state)
                        ->size('xs')
                        ->searchable()
                        ->limit(20)
                        ->extraAttributes(['class' => 'text-gray-900 dark:text-gray-100 text-sm font-bold']),
                ]),
            ])
            ->actions([
                DeleteAction::make()
                    ->iconButton()
                    ->extraAttributes([
                        'class' => 'bg-[#FFF0F2] dark:bg-rose-950/40 text-[#F43F5E] hover:bg-rose-100/80 rounded-2xl mr-1 p-2 transition-colors',
                    ]),
                FormModalActions::forEdit(EditAction::make())
                    ->iconButton()
                    ->modalHeading('Edit Beneficiary Type')
                    ->modalWidth('lg')
                    ->extraAttributes([
                        'class' => 'bg-[#FFF8F0] dark:bg-amber-950/40 text-[#D97706] hover:bg-amber-100/80 rounded-2xl  p-2 transition-colors',
                    ]),
            ])
            ->bulkActions([
                DeleteBulkAction::make(),
            ]);

    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBeneficiaryTypes::route('/'),
            // 'create' => CreateBeneficiaryType::route('/create'),
            // 'edit' => EditBeneficiaryType::route('/{record}/edit'),
        ];
    }
}
