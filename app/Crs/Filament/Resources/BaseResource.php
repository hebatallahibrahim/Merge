<?php

namespace App\Crs\Filament\Resources;

use App\Crs\Filament\Clusters\Settings;
use App\Crs\Support\TenantContext;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

abstract class BaseResource extends Resource
{
    protected static bool $isScopedToTenant = false;

    protected static UnitEnum|string|null $navigationGroup = 'MENU SETTINGS';

    protected static bool $shouldRegisterNavigation = true;



    // public static function canAccess(): bool
    // {
    //     return auth()->user()?->hasAnyRole(['super_admin', 'admin', 'viewer']) ?? false;
    // }

    // public static function canViewAny(): bool
    // {
    //     return auth()->user()?->hasAnyRole(['super_admin', 'admin', 'viewer']) ?? false;
    // }

    // public static function canEdit(Model $record): bool
    // {
    //     return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    // }

    // public static function canDelete(Model $record): bool
    // {
    //     return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    // }

    // public static function canCreate(): bool
    // {
    //     return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    // }

    // public static function getEloquentQuery(): Builder
    // {
    //     $query = parent::getEloquentQuery();
    //     $user = auth()->user();

    //     if (!$user) {
    //         return $query;
    //     }

    //     if ($user->isSuperAdmin()) {
    //         $tenantId = TenantContext::getSelectedTenantId();

    //         if ($tenantId) {
    //             return $query->where($query->getModel()->getTable() . '.tenant_id', $tenantId);
    //         }

    //         return $query;
    //     }

    //     return $query->where('tenant_id', $user->tenant_id);
    // }
}
