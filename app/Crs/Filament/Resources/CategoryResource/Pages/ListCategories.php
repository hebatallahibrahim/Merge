<?php

namespace App\Crs\Filament\Resources\CategoryResource\Pages;

use App\Crs\Filament\Resources\CategoryResource;
use App\Crs\Filament\Support\Actions\FormModalActions;
use App\Crs\Filament\Support\ActionBars\Presets\ResetTableSearchAction;
use App\Crs\Filament\Support\Pages\Concerns\PartiallyRendersListTabs;
use App\Crs\Filament\Support\Tables\CategoryTreeTable;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Models\Category;
use App\Crs\Support\CategoryTree;
use Filament\Actions;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Blade;
use Livewire\Attributes\On;

class ListCategories extends ListRecords
{
    use HasCustomBreadcrumbs;
    use PartiallyRendersListTabs;

    protected static string $resource = CategoryResource::class;

    public function getHeading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return 'Category Structure';
    }

    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return 'Manage your sectors, sub-sectors and child sectors. '
            . 'Use the + action on any category to create its next level.';
    }

    protected function getHeaderActions(): array
    {
        return [
            FormModalActions::forCreate(CreateAction::make())
                ->modalWidth('lg')
                ->createAnother(false)
                ->icon('heroicon-m-plus')
                ->after(fn($livewire) => $livewire->dispatch('category-changed')),
            ResetTableSearchAction::make(defaultTab: 'all'),
        ];
    }

    #[On('category-changed')]
    public function refreshTabs(): void
    {
        // Livewire re-renders the view, refreshing getTabs()
    }

    public function getFooter(): View|null
    {
        return view('crs.filament.categories.list-footer');
    }

    protected function getListTabsLayout(): string
    {
        return 'category-tree-tabs';
    }

    public function getTabs(): array
    {
        return (new CategoryTreeTable(CategoryTree::class))->tabs();
    }
}
