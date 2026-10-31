<?php

declare(strict_types=1);

namespace App\Filament\Resources\WaitingList;

use App\Domain\WaitingList\Models\WaitingListEntry;
use App\Filament\Resources\WaitingList\Pages\CreateWaitingListEntry;
use App\Filament\Resources\WaitingList\Pages\EditWaitingListEntry;
use App\Filament\Resources\WaitingList\Pages\ListWaitingListEntries;
use App\Filament\Resources\WaitingList\Schemas\WaitingListEntryForm;
use App\Filament\Resources\WaitingList\Tables\WaitingListEntriesTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class WaitingListEntryResource extends Resource
{
    protected static ?string $model = WaitingListEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $navigationLabel = 'Waiting list';

    // The page said "Waiting List Entries" under a menu item called "Waiting list".
    protected static ?string $pluralModelLabel = 'waiting list';

    protected static ?string $modelLabel = 'waiting list entry';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return WaitingListEntryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return WaitingListEntriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWaitingListEntries::route('/'),
            'create' => CreateWaitingListEntry::route('/create'),
            'edit' => EditWaitingListEntry::route('/{record}/edit'),
        ];
    }
}
