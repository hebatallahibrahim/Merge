<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/**
 * The home page, called Welcome rather than Dashboard at the client's
 * request of 10 November 2026. The title also names the sidebar link.
 */
class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Welcome';

    /**
     * Twelve columns on wide screens for the client's 2x2 layout of 28
     * November 2026: figures and notifications on top, engineering
     * approvals and action queues below. One column on narrow screens.
     */
    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 12];
    }
}
