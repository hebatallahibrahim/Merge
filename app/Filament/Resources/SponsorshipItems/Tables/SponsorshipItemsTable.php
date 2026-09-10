<?php

declare(strict_types=1);

namespace App\Filament\Resources\SponsorshipItems\Tables;

use App\Domain\Sponsorship\Models\SponsorshipItem;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The donation form catalogue.
 *
 * This is what lets an incoming gift become the right kind of project.
 * An item with no type set will need someone to decide per project.
 */
class SponsorshipItemsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('external_name')->label('Item')->searchable()->wrap()->limit(60),

                TextColumn::make('donor_price')
                    ->label('Donor price')
                    ->money('USD')
                    ->placeholder('Not set')
                    ->sortable(),

                IconColumn::make('creates_project')->label('Project')->boolean(),

                TextColumn::make('wellType.name')
                    ->label('Type')
                    ->placeholder('Undetermined')
                    ->color(fn (?string $state): string => $state === null ? 'warning' : 'gray'),

                TextColumn::make('countries.name')
                    ->label('Countries')->badge()->separator(',')->wrap()->limit(60),

                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->defaultSort('donor_price');
    }
}
