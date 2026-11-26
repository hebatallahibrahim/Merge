<?php

// use Filament\Widgets\Widget;
// use App\Crs\Filament\Pages\MenuSettings;

namespace App\Crs\Filament\Widgets;

use App\Crs\Filament\Pages\BackupManager;
use App\Crs\Filament\Pages\MenuSettings;
use App\Crs\Filament\Resources\UserResource;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class UserManagementWidgets extends BaseWidget
{
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    protected function getStats(): array
    {
        $stats = [];

        // if ($user?->hasRole('super_admin')) {
        //     $stats[] = Stat::make('Tenants Management', 'Tenants')
        //         ->description('Control corporate configurations and spaces')
        //         ->descriptionIcon('heroicon-o-building-office-2')
        //         ->color('gray')
        //         ->extraAttributes([
        //             'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border',
        //             'onclick' => "window.location.href='" . TenantResource::getUrl('index') . "'",
        //         ]);
        // }

        // $stats[] = Stat::make('Create User', '+ User')
        //     ->description('Add a new user to the system')
        //     ->descriptionIcon('heroicon-o-plus-circle')
        //     ->color('success')
        //     ->extraAttributes([
        //         'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border',
        //         'onclick' => "window.location.href='".UserResource::getUrl('create')."'",
        //     ]);

        $stats[] = Stat::make('Users Management', 'Users')
            ->description('Manage user accounts, roles, and permissions')
            ->descriptionIcon('heroicon-o-user-group')
            ->color('gray')
            ->extraAttributes([
                'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border',
                'onclick' => "window.location.href='" . UserResource::getUrl('index') . "'",
            ]);

        $stats[] = Stat::make('Edit menu', 'Menus')
            ->description('Configure menus, logs, categories and sectors')
            ->descriptionIcon('heroicon-o-cog-6-tooth')
            ->color('success')
            ->extraAttributes([
                'class' => 'cursor-pointer hover:bg-amber-500/10 dark:hover:bg-amber-500/5 hover:border-amber-500 transition rounded-xl border border-dashed border-amber-500/40',
                'onclick' => "window.location.href='" . MenuSettings::getUrl() . "'",
            ]);

        $stats[] = Stat::make('Account Profile', 'Profile')
            ->description('Manage your profile')
            ->descriptionIcon('heroicon-o-cog-6-tooth')
            ->color('warning')
            ->extraAttributes([
                'class' => 'cursor-pointer hover:bg-amber-500/10 dark:hover:bg-amber-500/5 hover:border-amber-500 transition rounded-xl border border-dashed border-amber-500/40',
                // 'onclick' => "window.location.href='" . MenuSettings::getUrl() . "'",
            ]);

        $stats[] = Stat::make('Backup Manager', 'Backups')
            ->description('Manage database backups and restore points')
            ->descriptionIcon('heroicon-o-archive-box')
            ->color('info')
            ->extraAttributes([
                'class' => 'cursor-pointer hover:bg-blue-500/10 transition rounded-xl border',
                'onclick' => "window.location.href='" . BackupManager::getUrl() . "'",
            ]);

        return $stats;
    }
}
