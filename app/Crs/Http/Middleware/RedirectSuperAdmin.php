<?php

namespace App\Crs\Http\Middleware;

use App\Crs\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;

class RedirectSuperAdmin
{
    public function handle(Request $request, Closure $next)
    {
        if (
            auth()->check() &&
            auth()->user()->isSuperAdmin() &&
            $request->is('admin') &&
            ! TenantContext::isFiltering()
        ) {
            return redirect('/crs/manage-tenants');
        }

        return $next($request);
    }
}
