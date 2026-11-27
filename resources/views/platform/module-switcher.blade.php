{{-- Top bar of both panels: move between the modules this person may open. Hidden with only one. --}}
@php
    $user = auth()->user();
    $modules = $user instanceof \App\Models\User ? $user->modules() : [];
    $current = filament()->getCurrentPanel()?->getId();
@endphp

@if (count($modules) > 1)
    <x-filament::dropdown placement="bottom-end" teleport>
        <x-slot name="trigger">
            <button type="button" class="platform-switcher-trigger" aria-label="Switch module" title="Switch module"
                style="display:inline-flex;align-items:center;justify-content:center;width:2.25rem;height:2.25rem;border-radius:.5rem;color:rgb(107 114 128)">
                <x-filament::icon icon="heroicon-o-squares-2x2" class="h-5 w-5" />
            </button>
        </x-slot>

        <x-filament::dropdown.list>
            @foreach ($modules as $module)
                <x-filament::dropdown.list.item tag="a" :href="$module->url()" :color="$module->value === $current ? 'primary' : 'gray'"
                    :icon="$module->value === $current ? 'heroicon-m-check' : null">
                    {{ $module->label() }}
                </x-filament::dropdown.list.item>
            @endforeach
            <x-filament::dropdown.list.item tag="a" :href="route('home')" icon="heroicon-o-home" color="gray">
                All modules
            </x-filament::dropdown.list.item>
        </x-filament::dropdown.list>
    </x-filament::dropdown>
@endif
