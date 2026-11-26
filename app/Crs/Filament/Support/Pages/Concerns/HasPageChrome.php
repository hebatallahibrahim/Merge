<?php

namespace App\Crs\Filament\Support\Pages\Concerns;

use App\Crs\Filament\Support\ActionBars\ResourceActionBar;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;

/**
 * Opt-in trait for ANY Filament page (Resource List/Create/Edit/View pages or custom Pages).
 *
 * Gives the page the shared layout:
 *   action bar -> breadcrumbs -> title -> description -> optional right-side controls -> content
 *
 * The action bar is fed by the page's native header actions, so the page keeps working
 * exactly as before. To define them in one place per Resource, add
 *   public static function actionBar(Page $page): ?ResourceActionBar
 * to the Resource. A page can override actionBar() to use its own set instead.
 *
 * NOTE: if the page class already defines getHeaderActions(), its actions are rendered in
 * the bar too — but then they are not driven by actionBar(). Move them into actionBar().
 */
trait HasPageChrome
{
    protected function actionBar(): ?ResourceActionBar
    {
        if (method_exists(static::class, 'getResource')) {
            $resource = static::getResource();

            if (method_exists($resource, 'actionBar')) {
                return $resource::actionBar($this);
            }
        }

        return null;
    }

    protected function getHeaderActions(): array
    {
        return $this->actionBar()?->getActions() ?? parent::getHeaderActions();
    }

    /**
     * Optional right-side controls next to the title (period selector, date range...).
     * Return a Blade view that may contain Livewire/Filament components, or null.
     */
    protected function getHeaderControls(): View | Htmlable | null
    {
        return null;
    }

    public function getHeader(): ?View
    {
        return view('crs.filament.components.page-header', [
            'actions' => $this->getCachedHeaderActions(),
            'controls' => $this->getHeaderControls(),
            'bulkActionsTarget' => $this->getStickyBulkActionsTarget(),
        ]);
    }

    public function getStickyBulkActionsTarget(): ?string
    {
        return $this->hasActionBarBulkActions() ? 'sticky-bulk-actions-' . $this->getId() : null;
    }

    protected function hasActionBarBulkActions(): bool
    {
        return false;
    }
}
