<?php

namespace App\Crs\Filament\Widgets;

use App\Crs\Filament\Pages\UserManagement;
use App\Crs\Filament\Resources\ProjectResource;
use App\Crs\Filament\Resources\ProjectResource\Widgets\ProjectOverview;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DashboardNavigationLinks extends BaseWidget
{
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';
    // protected ?string $description = 'Quick overview of the system';

    // public function getHeading(): string
    // {
    //     return 'Welcome ' . (ucfirst(auth()->user()?->name ?? 'User')) . ' 👋🏻';
    // }
    public static function canView(): bool
    {
        return auth()->user()?->can('View:DashboardNavigationLinks') ?? false;
    }



    // protected function getStats(): array
    // {
    //     // $stats = new ProjectOverview();

    //     // return $stats->getStats();
    //     // $user = auth()->user();


    //     // // 1. Create Program
    //     // // $stats[] = Stat::make('Create Program', '+ New Program')
    //     // //     ->description('Launch a new Program wizard instantly')
    //     // //     ->descriptionIcon('heroicon-o-plus-circle')
    //     // //     ->color('success')
    //     // //     ->extraAttributes([
    //     // //         'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border',
    //     // //         'onclick' => "window.location.href='".ProjectResource::getUrl('create')."'",
    //     // //     ]);

    //     // // 2. Program Management
    //     // $stats[] = Stat::make('Program Management', 'Programs')
    //     //     ->description('Track ongoing operations and Program workflows')
    //     //     ->descriptionIcon('heroicon-o-clipboard-document-list')
    //     //     ->color('success')
    //     //     ->extraAttributes([
    //     //         'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border',
    //     //         'onclick' => "window.location.href='" . ProjectResource::getUrl('index') . "'",
    //     //     ]);

    //     // $stats[] = Stat::make('Complince', 'Complince')
    //     //     ->description('under progress...')
    //     //     // ->descriptionIcon('heroicon-o-clipboard-document-list')
    //     //     ->color('warning')
    //     //     ->extraAttributes([
    //     //         'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border',
    //     //         // 'onclick' => "window.location.href='".ProjectResource::getUrl('index')."'",
    //     //     ]);

    //     // if ($user?->hasAnyRole(['super_admin', 'admin', 'viewer'])) {
    //     //     $stats[] = Stat::make('System Reports', 'Reports')
    //     //         ->description('View financial and operational analytics')
    //     //         ->descriptionIcon('heroicon-o-chart-bar')
    //     //         ->color('info')
    //     //         ->extraAttributes([
    //     //             'class' => 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800 transition rounded-xl border',
    //     //             'onclick' => "window.location.href='" . url('admin/projects-report') . "'",
    //     //         ]);
    //     // }

    //     // if ($user?->hasAnyRole(['super_admin', 'admin', 'viewer'])) {
    //     //     $stats[] = Stat::make('System Configuration', 'Settings')
    //     //         ->description('Manage tenant users, roles, and profiles')
    //     //         ->descriptionIcon('heroicon-o-user-group')
    //     //         ->color('gray')
    //     //         ->extraAttributes([
    //     //             'class' => 'cursor-pointer hover:bg-amber-500/10 dark:hover:bg-amber-500/5 hover:border-amber-500 transition rounded-xl border border-dashed border-amber-500/40',
    //     //             'onclick' => "window.location.href='" . UserManagement::getUrl() . "'",
    //     //         ]);
    //     // }


    // }
}
