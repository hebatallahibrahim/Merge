<?php

declare(strict_types=1);

namespace App\Filament\Resources\StageDurations\Tables;

use App\Filament\Resources\StageDurations\Schemas\StageDurationForm;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StageDurationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->description('A target date is the day a well entered its stage plus these days. A row for a country and type wins over one for either, which wins over the general row.')
            ->emptyStateHeading('No durations yet')
            ->emptyStateDescription('Until one is set, wells have no target date and no overdue alert.')
            ->columns([
                TextColumn::make('stage')
                    ->formatStateUsing(fn (?string $state): string => StageDurationForm::stages()[$state] ?? (string) $state)
                    ->sortable(),
                TextColumn::make('days')->numeric()->suffix(' days')->sortable(),
                TextColumn::make('country.name')->label('Country')->placeholder('All countries'),
                TextColumn::make('wellType.name')->label('Well type')->placeholder('All types'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->defaultSort('stage');
    }
}
