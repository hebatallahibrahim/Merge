<?php

namespace App\Crs\Filament\Resources\DonationCategoryResource\Pages;

use App\Crs\Filament\Resources\DonationCategoryResource;
use App\Crs\Filament\Support\Actions\FormModalActions;
use App\Crs\Filament\Support\ActionBars\Presets\ResetTableSearchAction;
use App\Crs\Filament\Support\Pages\Concerns\PartiallyRendersListTabs;
use App\Crs\Filament\Support\Tables\CategoryTreeTable;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Support\DonationCategoryTree;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;

class ListDonationCategories extends ListRecords
{
    use HasCustomBreadcrumbs;
    use PartiallyRendersListTabs;

    protected static string $resource = DonationCategoryResource::class;

    public function getHeading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return 'Donation Category Structure';
    }

    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return 'Manage donation categories, sub-categories, and child categories.';
    }

    protected function getHeaderActions(): array
    {
        return [
            FormModalActions::forCreate(CreateAction::make())
                ->label('Add New Donation Category')
                ->modalWidth('lg')
                ->createAnother(false)
                ->icon('heroicon-m-plus')
                ->after(fn () => $this->refreshTreeTabs()),
            ResetTableSearchAction::make(defaultTab: 'all'),
        ];
    }

    public function getFooter(): View|null
    {
        return view('crs.filament.categories.list-footer');
    }

    public function getTabs(): array
    {
        return (new CategoryTreeTable(DonationCategoryTree::class))->tabs();
    }

    protected function getListTabsLayout(): string
    {
        return 'category-tree-tabs';
    }

    public function refreshTreeTabs(): void
    {
        unset($this->cachedTabs);
        $this->flushCachedTableRecords();

        if (! isset($this->getCachedTabs()[$this->activeTab])) {
            $this->activeTab = $this->getDefaultActiveTab();
            $this->updatedActiveTab();
        }
    }
}
