<?php

namespace App\Crs\Filament\Resources\ActivityLogs\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

class ActivityLogForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Activity Log Details')
                    ->columns(2)
                    ->schema([
                        TextInput::make('causer.name')
                            ->label('User')
                            ->placeholder('System')
                            ->formatStateUsing(fn($record) => $record?->causer?->name),

                        TextInput::make('subject_type')
                            ->label('Model')
                            ->formatStateUsing(function ($state, ?Activity $record) {
                                if (!$state) {
                                    return Str::headline($record?->log_name ?? 'System');
                                }
                                return Str::headline(class_basename($state));
                            })
                            ->placeholder('—'),

                        TextInput::make('description')
                            ->label('Action')
                            ->formatStateUsing(fn($state, ?Activity $record) => $state ?? $record?->description),

                        DateTimePicker::make('created_at')
                            ->label('Created Date')
                            ->displayFormat('d/m/Y H:i'),
                    ]),

                Section::make('Changes')
                    ->collapsible()
                    ->schema([
                        // 1. Old Values: Empty State Message
                        Placeholder::make('old_values_empty')
                            ->label('Old Values')
                            ->content(new HtmlString('<span class="text-gray-400 dark:text-gray-500 italic">No previous values recorded</span>'))
                            ->visible(function (?Activity $record) {
                                if (!$record) {
                                    return true;
                                }
                                $old = $record->attribute_changes['old'] ?? data_get($record, 'properties.old', []);
                                return empty($old);
                            }),

                        // 2. Old Values: KeyValue Table (When Data Exists)
                        KeyValue::make('old_values')
                            ->label('Old Values')
                            ->keyLabel('Attribute')
                            ->valueLabel('Previous Value')
                            ->afterStateHydrated(function (KeyValue $component, ?Activity $record) {
                                if (!$record) {
                                    return;
                                }
                                $old = $record->attribute_changes['old'] ?? data_get($record, 'properties.old', []);
                                $component->state(is_array($old) ? $old : []);
                            })
                            ->visible(function (?Activity $record) {
                                if (!$record) {
                                    return false;
                                }
                                $old = $record->attribute_changes['old'] ?? data_get($record, 'properties.old', []);
                                return !empty($old);
                            }),

                        // 3. New Values: Empty State Message
                        Placeholder::make('new_values_empty')
                            ->label('New Values')
                            ->content(new HtmlString('<span class="text-gray-400 dark:text-gray-500 italic">No updated values recorded</span>'))
                            ->visible(function (?Activity $record) {
                                if (!$record) {
                                    return true;
                                }
                                $attributes = $record->attribute_changes['attributes'] ?? data_get($record, 'properties.attributes', []);
                                return empty($attributes);
                            }),

                        // 4. New Values: KeyValue Table (When Data Exists)
                        KeyValue::make('new_values')
                            ->label('New Values')
                            ->keyLabel('Attribute')
                            ->valueLabel('Updated Value')
                            ->afterStateHydrated(function (KeyValue $component, ?Activity $record) {
                                if (!$record) {
                                    return;
                                }
                                $attributes = $record->attribute_changes['attributes'] ?? data_get($record, 'properties.attributes', []);
                                $component->state(is_array($attributes) ? $attributes : []);
                            })
                            ->visible(function (?Activity $record) {
                                if (!$record) {
                                    return false;
                                }
                                $attributes = $record->attribute_changes['attributes'] ?? data_get($record, 'properties.attributes', []);
                                return !empty($attributes);
                            }),
                    ]),
            ]);
    }
}
