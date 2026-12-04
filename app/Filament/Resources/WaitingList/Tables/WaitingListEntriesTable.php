<?php

declare(strict_types=1);

namespace App\Filament\Resources\WaitingList\Tables;

use App\Domain\WaitingList\Models\WaitingListEntry;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The queue used when a donation names no country.
 *
 * Only entries that are both site-ready and have an approved partner are
 * eligible, so the "Eligible" column is the one that matters.
 */
class WaitingListEntriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('priority')->sortable()->badge(),
                TextColumn::make('country.name')->label('Country')->sortable()->searchable(),
                TextColumn::make('wellType.name')->label('Type')->placeholder('Any'),
                TextColumn::make('urgency')->placeholder('—')->sortable(),

                IconColumn::make('is_ready')->label('Site Ready')->boolean(),
                IconColumn::make('has_approved_implementer')->label('Partner')->boolean(),

                IconColumn::make('eligible')
                    ->label('Eligible')
                    ->boolean()
                    ->state(fn (?WaitingListEntry $r): bool => (bool) ($r?->is_active
                        && $r?->is_ready
                        && $r?->has_approved_implementer)),

                TextColumn::make('note')->limit(30)->placeholder('—')->toggleable(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->defaultSort('priority');
    }
}
