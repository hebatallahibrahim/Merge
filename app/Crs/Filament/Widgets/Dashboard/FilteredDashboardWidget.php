<?php

namespace App\Crs\Filament\Widgets\Dashboard;

use App\Crs\Support\ReadsDashboardFilters;
use Filament\Widgets\Widget;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

abstract class FilteredDashboardWidget extends Widget
{
    use ReadsDashboardFilters;

    // Mount the lightweight shell immediately so pageFilters is reactive before the widget is visible.
    protected static bool $isLazy = false;

    #[Locked]
    public bool $readyToLoad = false;

    public function loadWidget(): void
    {
        $this->readyToLoad = true;
    }

    public static function exportData(array $filters): array
    {
        return static::forExport($filters)->getViewData();
    }

    protected static function forExport(array $filters): static
    {
        $widget = new static;
        $widget->pageFilters = $filters;

        return $widget;
    }

    public function render(): View
    {
        if (!$this->readyToLoad) {
            return view('crs.filament.widgets.dashboard.filtered-widget-placeholder', [
                ...$this->getPlaceholderData(),
                'height' => $this->getPlaceholderHeight(),
            ]);
        }

        return parent::render();
    }
}
