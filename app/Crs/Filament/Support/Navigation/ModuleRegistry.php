<?php

namespace App\Crs\Filament\Support\Navigation;

use App\Crs\Filament\Pages\BackupManager;
use App\Crs\Filament\Pages\MenuSettings;
use App\Crs\Filament\Pages\ProjectsReport;
use App\Crs\Filament\Pages\System;
use App\Crs\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Crs\Filament\Resources\BeneficiaryTypeResource;
use App\Crs\Filament\Resources\CategoryResource;
use App\Crs\Filament\Resources\DonationCategoryResource;
use App\Crs\Filament\Resources\GoalResource;
use App\Crs\Filament\Resources\PartnerResource;
use App\Crs\Filament\Resources\ProjectResource;
use App\Crs\Filament\Resources\ProjectResource\Pages\DeletedProjects;
use App\Crs\Filament\Resources\ProjectResource\Pages\DraftProjects;
use App\Crs\Filament\Resources\ReportHistories\ReportHistoryResource;
use App\Crs\Filament\Resources\Roles\RoleResource;
use App\Crs\Filament\Resources\SavedReportTypes\SavedReportTypeResource;
use App\Crs\Filament\Resources\UserResource;
use Filament\Support\Icons\Heroicon;

/**
 * Single source of truth for the topbar modules and their dropdown entries.
 */
final class ModuleRegistry
{
    /** @return array<Module> modules visible to the current user, in order */
    public static function visible(): array
    {
        return array_values(array_filter(static::all(), fn(Module $m) => $m->isVisible()));
    }

    /** @return array<Module> */
    public static function all(): array
    {
        return [
            Module::make('projects', 'Programs')
                ->icon(Heroicon::OutlinedFolder)
                ->items([
                    ModuleItem::resource(ProjectResource::class, 'index', 'Explore Programs'),
                    ModuleItem::resource(ProjectResource::class, 'create', 'Add New Program')
                        ->visibleWhen(fn() => ProjectResource::canCreate()),
                    ModuleItem::resource(ProjectResource::class, 'drafts', 'Drafts')
                        ->visibleWhen(fn() => DraftProjects::canAccess()),
                    ModuleItem::resource(ProjectResource::class, 'deleted', 'Deleted Programs')
                        ->visibleWhen(fn() => DeletedProjects::canAccess()),
                    ModuleItem::resource(GoalResource::class)->section('Program Settings'),
                    ModuleItem::resource(CategoryResource::class)->section('Program Settings'),
                    ModuleItem::resource(DonationCategoryResource::class)->section('Program Settings'),
                    ModuleItem::resource(BeneficiaryTypeResource::class)->section('Program Settings'),
                    ModuleItem::resource(PartnerResource::class)->section('Program Settings'),
                ]),

            Module::make('reports', 'Reports')
                ->icon(Heroicon::OutlinedChartBar)
                ->items([
                    ModuleItem::page(ProjectsReport::class, 'New Report'),
                    ModuleItem::resource(SavedReportTypeResource::class, label: 'Ready Reports'),
                    ModuleItem::resource(ReportHistoryResource::class, label: 'Reports History'),
                ]),

            Module::make('system-settings', 'System Settings')
                ->icon(Heroicon::OutlinedCog6Tooth)
                ->items([
                    // // ModuleItem::page(MenuSettings::class, 'Program Settings Overview')->section('Program Settings'),
                    // ModuleItem::resource(CategoryResource::class)->section('Program Settings'),
                    // ModuleItem::resource(BeneficiaryTypeResource::class)->section('Program Settings'),
                    // ModuleItem::resource(DonationCategoryResource::class)->section('Program Settings'),
                    // ModuleItem::resource(GoalResource::class)->section('Program Settings'),
                    // ModuleItem::resource(PartnerResource::class)->section('Program Settings'),
                    // ModuleItem::page(System::class, 'Overview')->section('System'),
                    ModuleItem::resource(UserResource::class),
                    ModuleItem::resource(RoleResource::class),
                    ModuleItem::resource(ActivityLogResource::class),
                    ModuleItem::page(BackupManager::class),
                ]),
        ];
    }
}
