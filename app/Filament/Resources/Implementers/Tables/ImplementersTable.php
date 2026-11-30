<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\Tables;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Models\Country;
use App\Filament\Resources\Implementers\ImplementerResource;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ImplementersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable()->sortable()->weight('bold')->placeholder('—'),
                TextColumn::make('name')->searchable()->sortable()->wrap(),

                // Partners work across borders, so this is a list.
                TextColumn::make('countries.name')
                    ->label('Countries')->badge()->color('gray')->separator(',')->wrap(),

                TextColumn::make('rates')
                    ->label('Rates set')
                    ->state(fn (?Implementer $record): int => $record?->prices()->count() ?? 0)
                    ->badge()
                    ->color(fn (?int $state): string => ($state ?? 0) > 0 ? 'success' : 'warning')
                    ->tooltip(fn (?int $state): ?string => ($state ?? 0) === 0
                        ? 'No agreed rate on file. Contracting will need an override price.'
                        : null),

                TextColumn::make('contact_email')->placeholder('—')->toggleable(),

                // The client's Operations workflow, Screen 01: how many
                // wells each partner has; the partner's page lists them.
                TextColumn::make('projects_count')
                    ->label('Assigned projects')
                    ->counts('projects')
                    ->badge()
                    ->color(fn (?int $state): string => ($state ?? 0) > 0 ? 'info' : 'gray')
                    ->sortable(),

                IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->filters([
                SelectFilter::make('country')
                    ->label('Country')
                    ->options(fn (): array => Country::orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->query(fn ($query, array $data) => $data['value']
                        ? $query->whereHas('countries', fn ($q) => $q->whereKey($data['value']))
                        : $query),
            ])
            // A click on a row opens the partner's profile and its wells.
            ->recordUrl(fn (Implementer $record): string => ImplementerResource::getUrl('view', ['record' => $record]))
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->defaultSort('name');
    }
}
