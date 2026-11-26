<?php

declare(strict_types=1);

namespace App\Filament\Resources\Staff\Tables;

use App\Enums\UserRole;
use App\Filament\Resources\Staff\Schemas\StaffForm;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class StaffTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('role')
                    ->badge()
                    ->formatStateUsing(fn (?UserRole $state): string => $state?->label() ?? 'No role'),
                TextColumn::make('created_at')->label('Since')->date('d M Y')->sortable(),
            ])
            ->filters([SelectFilter::make('role')->options(StaffForm::roles())])
            ->recordActions([
                EditAction::make(),
                // Not offered on your own login: it would be refused, and
                // the modal used to stay open with no word why.
                DeleteAction::make()->visible(fn ($record): bool => ! $record->is(auth()->user())),
            ])
            ->defaultSort('name');
    }
}
