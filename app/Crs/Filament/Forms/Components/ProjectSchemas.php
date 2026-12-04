<?php

namespace App\Crs\Filament\Forms\Components;

use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class ProjectSchemas
{
    protected static function scopedQuery(string $modelClassName)
    {
        $query = $modelClassName::query();

        // if (!app()->bound('currentTenant')) {
        //     $query->withoutGlobalScopes();
        // }

        return $query;
    }

    public static function make(
        string $modelClassName,
        string $parentField = 'category_id',
        string $subField = 'sub_category_id',
        string $childField = 'child_category_id',
        string $parentLabel = 'Sector',
        string $subLabel = 'Sub_Sector',
        string $childLabel = 'Child_Sector',
        bool $multipleChild = false
    ): array {
        $isCompliance = auth()->user()?->email === 'Compliance_manager@crs.com';

        return [
            Select::make($parentField)
                ->label($parentLabel)
                ->options(
                    static::scopedQuery($modelClassName)
                        ->whereNull('main_category_id')
                        ->pluck('name', 'id')
                )
                ->live()
                ->preload()
                ->afterStateUpdated(function (Set $set) use ($subField, $childField) {
                    $set($subField, null);
                    $set($childField, null);
                })
                ->required()
                ->native(false)
                ->selectablePlaceholder(false),

            Select::make($subField)
                ->label($subLabel)
                ->options(
                    fn(Get $get) => !$get($parentField) ? [] : static::scopedQuery($modelClassName)
                        ->where('main_category_id', $get($parentField))
                        ->pluck('name', 'id')
                )
                ->live()
                ->preload()
                ->placeholder('Select an option')
                ->disabled(fn(Get $get) => !$get($parentField))
                ->afterStateUpdated(fn(Set $set) => $set($childField, null))
                // ->required(function (Get $get) use ($parentField, $modelClassName, $isCompliance): bool {
                //     if ($isCompliance) {
                //         return false;
                //     }
                //     if (!$get($parentField)) {
                //         return false;
                //     }

                //     return static::scopedQuery($modelClassName)->where('main_category_id', $get($parentField))->exists();
                // })
                ->markOptional()
                ->native(false)
                ->selectablePlaceholder(false),

            Select::make($childField)
                ->label($childLabel)
                ->multiple($multipleChild)
                ->formatStateUsing($multipleChild ? function ($state): array {
                    $ids = is_string($state) ? json_decode($state, true) : $state;

                    return array_values(array_filter((array) $ids, 'is_numeric'));
                } : null)
                ->dehydrateStateUsing($multipleChild
                    ? fn ($state): ?string => filled($state) ? json_encode(array_map('intval', (array) $state), JSON_THROW_ON_ERROR) : null
                    : null)

                ->options(
                    fn(Get $get) => !$get($subField) ? [] : static::scopedQuery($modelClassName)
                        ->where('main_category_id', $get($subField))
                        ->pluck('name', 'id')
                )
                ->preload()
                ->markOptional()
                ->native(false)
                ->selectablePlaceholder(false),
        ];
    }
}
