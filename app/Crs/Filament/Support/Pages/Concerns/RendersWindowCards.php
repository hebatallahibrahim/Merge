<?php

namespace App\Crs\Filament\Support\Pages\Concerns;

use Filament\Support\Livewire\Partials\PartialsComponentHook;
use Illuminate\Contracts\View\View;

trait RendersWindowCards
{
    abstract protected function windowCardsView(): View;

    protected function renderWindowCards(): void
    {
        app(PartialsComponentHook::class)->renderPartial(
            $this,
            fn (): array => ['open-window-cards' => $this->windowCardsView()],
        );
    }
}
