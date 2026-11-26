<?php

namespace App\Crs\Filament\Support\ActionBars\Presets;

use Filament\Actions\Action;
use Filament\Tables\Contracts\HasTable;

final class ResetTableSearchAction
{
    public static function make(?string $defaultTab = null): Action
    {
        return Action::make('resetSearchAndFilters')
            ->label('Reset Search & Filters')
            ->icon('heroicon-o-arrow-path')
            ->visible(fn (HasTable $livewire): bool => filled($livewire->getTableSearch())
                || collect($livewire->tableColumnSearches)->contains(fn ($search): bool => filled($search))
                || $livewire->getTable()->isFiltered()
                || ($defaultTab !== null && filled($livewire->activeTab) && $livewire->activeTab !== $defaultTab))
            ->action(function (HasTable $livewire) use ($defaultTab): void {
                if ($defaultTab !== null && $livewire->activeTab !== $defaultTab) {
                    $livewire->activeTab = $defaultTab;
                    $livewire->updatedActiveTab();
                }

                $livewire->removeTableFilters();
            });
    }
}
