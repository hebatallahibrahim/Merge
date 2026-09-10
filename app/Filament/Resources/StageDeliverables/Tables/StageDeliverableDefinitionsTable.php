<?php

declare(strict_types=1);

namespace App\Filament\Resources\StageDeliverables\Tables;

use App\Domain\Engineering\Models\EngineeringStage;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class StageDeliverableDefinitionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('stage')
                    ->formatStateUsing(fn (?EngineeringStage $state): string => $state?->label() ?? '—')
                    ->sortable()->wrap(),

                TextColumn::make('name')->searchable()->wrap(),

                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state ? str($state)->headline()->toString() : '—'),

                TextColumn::make('minimum_count')->label('Min'),
                TextColumn::make('wellType.name')->label('Type')->placeholder('All'),
                IconColumn::make('is_required')->label('Required')->boolean(),

                // Provisional rows were derived by us, not supplied by
                // Engineering. Shown so they get reviewed rather than
                // quietly becoming the standard.
                TextColumn::make('is_provisional')
                    ->label('Source')
                    ->badge()
                    ->formatStateUsing(fn (?bool $state): string => $state ? 'Provisional' : 'Confirmed')
                    ->color(fn (?bool $state): string => $state ? 'warning' : 'success'),
            ])
            ->filters([
                SelectFilter::make('stage')
                    ->options(fn (): array => collect(EngineeringStage::cases())
                        ->mapWithKeys(fn (EngineeringStage $s) => [$s->value => $s->label()])->all()),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->emptyStateHeading('No deliverables defined yet')
            ->emptyStateDescription('Run the StageDeliverableSeeder for a provisional set, or add the confirmed list from Engineering.')
            ->defaultSort('stage');
    }
}
