<?php

declare(strict_types=1);

namespace App\Filament\Resources\SponsorshipItems;

use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Filament\Resources\SponsorshipItems\Pages\CreateSponsorshipItem;
use App\Filament\Resources\SponsorshipItems\Pages\EditSponsorshipItem;
use App\Filament\Resources\SponsorshipItems\Pages\ListSponsorshipItems;
use App\Filament\Resources\SponsorshipItems\Schemas\SponsorshipItemForm;
use App\Filament\Resources\SponsorshipItems\Tables\SponsorshipItemsTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class SponsorshipItemResource extends Resource
{
    protected static ?string $model = SponsorshipItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static ?string $navigationLabel = 'Form items';

    protected static string|\UnitEnum|null $navigationGroup = 'Reference data';

    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return SponsorshipItemForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SponsorshipItemsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSponsorshipItems::route('/'),
            'create' => CreateSponsorshipItem::route('/create'),
            'edit' => EditSponsorshipItem::route('/{record}/edit'),
        ];
    }
}
