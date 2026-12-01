<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations;

use App\Domain\Donation\Models\Donation;
use App\Filament\Resources\Donations\Pages\CreateDonation;
use App\Filament\Resources\Donations\Pages\EditDonation;
use App\Filament\Resources\Donations\Pages\ListDonations;
use App\Filament\Resources\Donations\Pages\SendDonationEmail;
use App\Filament\Resources\Donations\Pages\ViewDonation;
use App\Filament\Resources\Donations\RelationManagers\CommunicationsRelationManager;
use App\Filament\Resources\Donations\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Donations\RelationManagers\ProjectsRelationManager;
use App\Filament\Resources\Donations\Schemas\DonationForm;
use App\Filament\Resources\Donations\Schemas\DonationInfolist;
use App\Filament\Resources\Donations\Tables\DonationsTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class DonationResource extends Resource
{
    protected static ?string $model = Donation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return DonationForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return DonationInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DonationsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDonations::route('/'),
            'create' => CreateDonation::route('/create'),
            'view' => ViewDonation::route('/{record}'),
            'edit' => EditDonation::route('/{record}/edit'),
            'email' => SendDonationEmail::route('/{record}/email'),
        ];
    }

    public static function getRelations(): array
    {
        // The tabs of the client's donation screen, in its order.
        return [
            ProjectsRelationManager::class,
            CommunicationsRelationManager::class,
            DocumentsRelationManager::class,
        ];
    }
}
