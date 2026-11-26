<?php

namespace App\Crs\Filament\Resources;

use App\Crs\Filament\Support\Actions\FormModalActions;
use App\Crs\Filament\Resources\PartnerResource\Pages;
use App\Crs\Filament\Resources\PartnerResource\Pages\CreatePartner;
use App\Crs\Filament\Resources\PartnerResource\Pages\EditPartner;
use App\Crs\Filament\Resources\PartnerResource\Pages\ListPartners;
use App\Crs\Models\Partner;
use App\Crs\Models\Tenant;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PartnerResource extends BaseResource
{
    protected static ?string $model = Partner::class;
    protected static ?int $navigationSort = 5;
    protected static ?string $navigationParentItem = 'Program Settings';
    // protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ViewAny:Partner') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(100),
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
                        ->limit(20)
                        ->tooltip(fn(string $state): string => $state)
                        ->size('xs')
                        ->searchable()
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
                    ->modalHeading('Edit Partner')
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
            'index' => ListPartners::route('/'),
            // 'create' => CreatePartner::route('/create'),
            // 'edit' => EditPartner::route('/{record}/edit'),
        ];
    }
}
