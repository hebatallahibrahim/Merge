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
        return parent::getTabsContentComponent()->extraAttributes([
            'class' => 'resource-list-tabs ' . $this->getListTabsLayout(),
            'wire:loading.class' => 'is-loading',
            'wire:target' => 'activeTab',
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
