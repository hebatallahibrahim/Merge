<?php

namespace App\Crs\Models\Concerns;

use App\Crs\Models\Scopes\TenantScope;
use App\Crs\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function ($model) {
            if (app()->bound('currentTenant') && empty($model->tenant_id)) {
                $model->tenant_id = app('currentTenant')->id;
            }
        });
        // static::addGlobalScope('tenant', function (Builder $builder) {
        //     if (app()->bound('currentTenant')) {
        //         $builder->where(
        //             $builder->getModel()->getTable() . '.tenant_id',
        //             app('currentTenant')->id
        //         );
        //     }
        // });
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
}
