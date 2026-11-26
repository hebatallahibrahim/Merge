<?php

namespace App\Crs\Support;

use App\Crs\Models\Tenant;
use App\Crs\Models\User;

class TenantContext
{
    public const SESSION_KEY = 'selected_tenant_id';

    public static function select(string $tenantId): void
    {
        session([self::SESSION_KEY => $tenantId]);
    }

    public static function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    public static function getSelectedTenantId(): ?string
    {
        $tenantId = session(self::SESSION_KEY);

        return is_string($tenantId) && $tenantId !== '' ? $tenantId : null;
    }

    public static function getSelectedTenant(): ?Tenant
    {
        $tenantId = self::getSelectedTenantId();

        return $tenantId ? Tenant::find($tenantId) : null;
    }

    public static function isFiltering(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->isSuperAdmin()
            && self::getSelectedTenantId() !== null;
    }

    public static function resolveTenant(): ?Tenant
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return null;
        }

        if ($user->tenant_id) {
            return Tenant::find($user->tenant_id);
        }

        if ($user->isSuperAdmin()) {
            return self::getSelectedTenant();
        }

        return null;
    }

    public static function resolveTenantId(): ?string
    {
        return self::resolveTenant()?->id;
    }
}
