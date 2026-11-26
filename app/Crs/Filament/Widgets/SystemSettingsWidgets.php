<?php

namespace App\Crs\Filament\Widgets;

use App\Crs\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Crs\Filament\Resources\BeneficiaryTypeResource;
use App\Crs\Filament\Resources\CategoryResource;
use App\Crs\Filament\Resources\DonationCategoryResource;
use App\Crs\Filament\Resources\GoalResource;
use App\Crs\Filament\Resources\PartnerResource;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SystemSettingsWidgets extends BaseWidget
{
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    protected function getStats(): array
    {
        return [
            Stat::make('Strategic Goals', 'Goals')
                ->description('Define and track targets and key achievements')
                ->descriptionIcon('heroicon-o-trophy')
                ->color('warning')
                ->extraAttributes([
                    'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border',
                    'onclick' => "window.location.href='" . GoalResource::getUrl('index') . "'",
                ]),

            Stat::make('General Categories', 'Categories')
                ->description('Configure system-wide main classifications')
                ->descriptionIcon('heroicon-o-squares-2x2')
                ->color('warning')
                ->extraAttributes([
                    'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border',
                    'onclick' => "window.location.href='" . CategoryResource::getUrl('index') . "'",
                ]),

            Stat::make('Donation Sectors', 'Donations')
                ->description('Manage funding pools and charity categories')
                ->descriptionIcon('heroicon-o-heart')
                ->color('warning')
                ->extraAttributes([
                    'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border',
                    'onclick' => "window.location.href='" . DonationCategoryResource::getUrl('index') . "'",
                ]),

            Stat::make('Beneficiary Profiles', 'Beneficiaries')
                ->description('Classify target audiences receiving support')
                ->descriptionIcon('heroicon-o-identification')
                ->color('warning')
                ->extraAttributes([
                    'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border',
                    'onclick' => "window.location.href='" . BeneficiaryTypeResource::getUrl('index') . "'",
                ]),

            Stat::make('Partners', 'Partners')
                ->description('Manage and view all success partners')
                ->descriptionIcon('heroicon-o-hand-raised')
                ->color('success')
                ->extraAttributes([
                    'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border select-none',
                    'onclick' => "window.location.href='" . PartnerResource::getUrl('index') . "'",
                ]),

            Stat::make('Activity Log', 'Logs')
                ->description('Monitor system changes and user actions')
                ->descriptionIcon('heroicon-o-queue-list')
                ->color('info')
                ->extraAttributes([
                    'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border',
                    'onclick' => "window.location.href='" . ActivityLogResource::getUrl('index') . "'", // ظبط المسار حسب الـ Slug عندك
                ]),
        ];
    }
}
