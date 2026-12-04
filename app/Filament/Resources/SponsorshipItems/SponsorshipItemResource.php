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

    // One name in the menu, page title and buttons; it was "Form items"
    // in the menu and "Sponsorship Items" on the page.
    protected static ?string $navigationLabel = 'Donation Form Items';

    protected static ?string $modelLabel = 'donation form item';

    protected static ?string $pluralModelLabel = 'donation form items';

    protected static string|\UnitEnum|null $navigationGroup = 'System Settings';

    // Reached from System Settings at the foot of the side menu and from
    // the top menu (client's menu order, 28 November 2026).
    protected static bool $shouldRegisterNavigation = false;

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
