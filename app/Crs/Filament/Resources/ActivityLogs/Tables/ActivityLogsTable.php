<?php

namespace App\Crs\Filament\Resources\ActivityLogs\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

class ActivityLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->searchable(false)
            ->columns([
                // 1. User (Causer)
                TextColumn::make('causer.name')
                    ->label('User')
                    ->placeholder('System')
                    ->searchable()
                    ->sortable(),

                // 2. Model
                TextColumn::make('subject_type')
                    ->label('Model')
                    ->formatStateUsing(function ($state, Activity $record) {
                        if (!$state) {
                            return Str::headline($record->log_name ?? 'System');
                        }


                        return Str::headline(class_basename($state));
                    })
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(),


                // 3. Action
                TextColumn::make('description')
                    ->label('Action')
                    ->formatStateUsing(fn($state, Activity $record) => $state ?? $record->description)
                    ->sortable()
                    ->searchable(),

                // 4. Created Date
                TextColumn::make('created_at')
                    ->label('Created Date')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                // 5. Changes
                TextColumn::make('attribute_changes')
                    ->label('Changes')
                    ->formatStateUsing(function ($state) {
                        $attributes = $state['attributes'] ?? $state ?? [];

                        if (empty($attributes) || !is_array($attributes)) {
                            return '—';
                        }

                        return collect($attributes)
                            ->map(fn($value, $key) => "{$key}: " . (is_array($value) ? json_encode($value) : $value))
                            ->implode(' | ');
                    })
                    ->wrap()
                    ->limit(50)
                    ->searchable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([
                ViewAction::make()
                    ->slideOver(),
            ])->bulkActions([
                    DeleteBulkAction::make()
                        ->disabled()
                ])->disabledSelection();
        // No delete actions: the audit log must be append-only (BUG-017).
    }
}
