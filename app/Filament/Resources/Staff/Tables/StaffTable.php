<?php

declare(strict_types=1);

namespace App\Filament\Resources\Staff\Tables;

use App\Enums\UserRole;
use App\Filament\Resources\Staff\Schemas\StaffForm;
use App\Models\User;
use App\Platform\AccountRemoval;
use App\Platform\Module;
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
                    ->formatStateUsing(fn (?UserRole $state): string => $state?->label() ?? 'No role')
                    // A CRS account with no wells role: pick one to let them in.
                    ->placeholder('No wells access'),
                TextColumn::make('created_at')->label('Since')->date('d M Y')->sortable(),
            ])
            ->filters([SelectFilter::make('role')->options(StaffForm::roles())])
            ->recordActions([
                EditAction::make(),
                // The account may also open the CRS: then only the wells access goes.
                DeleteAction::make()->using(fn (User $record) => AccountRemoval::remove($record, Module::Wells)),
            ])
            ->defaultSort('name');
    }
}
