<?php

namespace App\Crs\Livewire;

use Filament\Facades\Filament;
use Filament\Livewire\DatabaseNotifications;
use Filament\Support\Livewire\Partials\PartialsComponentHook;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class AdminDatabaseNotifications extends DatabaseNotifications
{
    #[Locked]
    public int $renderedUnreadCount = 0;

    public function getPollingInterval(): ?string
    {
        return null;
    }

    public function getUnreadNotificationsCount(): int
    {
        return $this->renderedUnreadCount = parent::getUnreadNotificationsCount();
    }

    public function pollNotifications(bool $drawerOpen): void
    {
        if (! $drawerOpen && $this->renderedUnreadCount === parent::getUnreadNotificationsCount()) {
            app(PartialsComponentHook::class)->skipPartialRender($this);
        }
    }

    public function render(): View
    {
        return view('crs.livewire.admin-database-notifications', [
            'pollingInterval' => Filament::getDatabaseNotificationsPollingInterval(),
        ]);
    }
}
