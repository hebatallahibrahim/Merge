<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Widgets;

use App\Enums\UserRole;
use Filament\Widgets\Widget;

/**
 * The strip across the top of the donations list for Donor Care, naming
 * the three things the role does (the client's Donor Care design, 28
 * November 2026, Screen 01).
 */
class DonorCareRoleStrip extends Widget
{
    protected string $view = 'filament.donations.donor-care-role-strip';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->role === UserRole::DonorCare;
    }
}
