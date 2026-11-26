<?php

namespace App\Crs\Filament\Widgets;

use App\Crs\Models\Tenant;
use Filament\Widgets\Widget;
use Illuminate\Contracts\View\View;

class TenantOverview extends Widget
{
    protected string $view = 'crs.filament.widgets.tenant-overview';

    protected int|string|array $columnSpan = 'full';

    public function render(): View
    {
        // بنجيب البيانات ونبعتها للـ Blade بتاعه
        return view(static::$view, [
            'tenants' => Tenant::all(),
        ]);
    }
}
