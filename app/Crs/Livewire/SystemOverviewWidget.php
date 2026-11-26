<?php

namespace App\Crs\Livewire;

use App\Crs\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Crs\Filament\Resources\Roles\RoleResource;
use App\Crs\Filament\Resources\UserResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SystemOverviewWidget extends StatsOverviewWidget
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
            Stat::make('User Management', 'Users')
                ->description('Manage user accounts and details')
                ->descriptionIcon('heroicon-o-users')
                ->color('primary')
                ->extraAttributes([
                    'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border select-none',
                    'onclick' => "window.location.href='" . UserResource::getUrl('index') . "'",
                ]),

            Stat::make('Roles & Permissions', 'Access Control')
                ->description('Manage role privileges and security permissions')
                ->descriptionIcon('heroicon-o-shield-check')
                ->color('warning')
                ->extraAttributes([
                    'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border select-none',
                    'onclick' => "window.location.href='" . RoleResource::getUrl('index') . "'",
                ]),

            Stat::make('Activity Logs', 'Audit Logs')
                ->description('Monitor system activity, changes, and user actions')
                ->descriptionIcon('heroicon-o-queue-list')
                ->color('info')
                ->extraAttributes([
                    'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border select-none',
                    'onclick' => "window.location.href='" . ActivityLogResource::getUrl('index') . "'",
                ]),

            Stat::make('System Backups', 'Database Backups')
                ->description('Create, download, and manage system backups')
                ->descriptionIcon('heroicon-o-server-stack')
                ->color('success')
                ->extraAttributes([
                    'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border select-none',
                    'onclick' => "window.location.href='" . \App\Crs\Filament\Pages\BackupManager::getUrl() . "'",
                ]),
        ];
    }
}
