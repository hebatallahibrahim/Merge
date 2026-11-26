<x-filament-panels::page>

    
    {{-- <div class="mb-6 flex flex-wrap gap-4 items-end">
        
        <div class="flex-1 min-w-[220px]">
            <x-filament-forms::label>الدولة</x-filament-forms::label>
            <x-filament-forms::select
                :options="\App\Crs\Helpers\CountryHelper::list()"
                wire:model.live.debounce.500ms="table.filters.country.value"
                placeholder="اختر الدولة"
                searchable
                />
            </div>
        </div> --}}

        {{ $this->table }}
        
</x-filament-panels::page>