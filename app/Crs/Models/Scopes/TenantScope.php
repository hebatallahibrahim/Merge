<?php

namespace App\Crs\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (app()->bound('currentTenant')) {
            $builder->where(
                // 'tenant_id',
                $model->getTable().'.tenant_id',
                app('currentTenant')->id
            );
        }
    }
}
