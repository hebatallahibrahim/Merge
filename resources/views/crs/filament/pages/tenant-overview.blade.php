<x-filament-panels::page>
    
    {{-- المحاولة الأولى: إجبار فيلامينت على رندرة الـ Header Widgets الافتراضية --}}
    @if (count($this->getHeaderWidgets()))
        <div class="flex flex-col gap-y-6 shadow-sm mb-6">
            @livewire(\App\Crs\Filament\Widgets\TenantOverview::class)
        </div>
    @else
        {{-- المحاولة الثانية: لو الـ Lifecycle مهيس، هنده عليه مباشرة كـ Livewire --}}
        <div class="w-full">
            @livewire('app.filament.widgets.tenant-overview')
        </div>
    @endif

</x-filament-panels::page>