<?php

namespace App\Crs\Filament\Widgets;

use App\Crs\Filament\Resources\ProjectResource;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class ProjectTableWidget extends BaseWidget
{
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()->hasAnyRole(['super_admin', 'admin']);
    }

    public function table(Table $table): Table
    {

        return ProjectResource::table($table)
            ->query(ProjectResource::getEloquentQuery())
            ->headerActions([]) // سيبها فاضية لو مش عايز زرار "Create" يظهر في الـ Dashboard
            ->actions([]);
        // return $table
        //     ->query(
        //         // ...
        //     )
        //     ->columns([
        //         // ...
        //     ]);
    }
}
