<?php

namespace App\Crs\Filament\Support\Pages\Concerns;

use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Livewire\Partials\PartialsComponentHook;
use Illuminate\Contracts\View\View;

trait PartiallyRendersListTabs
{
    use HasPageChrome {
        getHeader as private getPageChromeHeader;
    }

    abstract protected function getListTabsLayout(): string;

    public function getHeader(): ?View
    {
        return $this->getPageChromeHeader()?->with('partial', 'resource-list-header');
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->extraAttributes(['wire:partial' => 'resource-list']);
    }

    public function getTabsContentComponent(): Component
    {
        $tabs = parent::getTabsContentComponent()->view('crs.filament.components.resource-list-navigation', [
            'layout' => $this->getListTabsLayout(),
        ]);

        return $tabs->extraAttributes([
            'class' => 'resource-list-tabs ' . $this->getListTabsLayout(),
            'wire:loading.class' => 'is-loading',
            'wire:target' => 'activeTab',
            'x-data' => <<<'JS'
                {
                    selectedTab: null,
                    selectionObserver: null,

                    init() {
                        this.selectionObserver = new MutationObserver(() => this.readSelectedTab());
                        this.selectionObserver.observe(this.$root, {
                            childList: true,
                            subtree: true,
                            attributeFilter: ['aria-selected'],
                        });
                        this.$nextTick(() => this.readSelectedTab());
                    },

                    destroy() {
                        this.selectionObserver?.disconnect();
                    },

                    readSelectedTab() {
                        const selected = this.$root.querySelector(':scope > .fi-tabs > [aria-selected=true]');
                        if (selected === this.selectedTab) return;

                        const animate = this.selectedTab !== null;
                        this.selectedTab = selected;
                        this.revealSelectedTab(animate);
                    },

                    revealSelectedTab(animate = false) {
                        const selected = this.selectedTab;
                        if (!selected) return;

                        const strip = selected.parentElement;
                        if (strip.scrollWidth <= strip.clientWidth) return;
                        if (animate) strip.scrollTo({ left: strip.scrollLeft, behavior: 'instant' });

                        const tab = selected.getBoundingClientRect();
                        const viewport = strip.getBoundingClientRect();
                        const offset = tab.left < viewport.left
                            ? tab.left - viewport.left
                            : Math.max(0, tab.right - viewport.right);

                        if (offset) {
                            const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                            strip.scrollBy({ left: offset, behavior: animate && !reducedMotion ? 'smooth' : 'instant' });
                        }
                    },
                }
                JS,
            'x-on:resize.window.debounce.100ms' => 'revealSelectedTab()',
        ]);
    }

    // Only a Livewire property update should use partials. Actions can change the tab as part of a larger update.
    public function updatedPartiallyRendersListTabs(string $property): void
    {
        if ($property !== 'activeTab') {
            return;
        }

        app(PartialsComponentHook::class)->renderPartial($this, fn (): array => [
            'resource-list-header' => $this->getHeader(),
            'resource-list' => view('crs.filament.components.resource-list-content'),
        ]);
    }
}
