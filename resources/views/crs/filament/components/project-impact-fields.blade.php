@if ($getLivewire()->projectImpactReady)
    {!! $field->toEmbeddedHtml() !!}
@else
    <div x-intersect.once="$wire.loadProjectImpactFields()">
        <x-filament::button color="gray" size="sm" wire:click="loadProjectImpactFields"
            wire:loading.attr="disabled" wire:target="loadProjectImpactFields">
            Load impact fields
        </x-filament::button>
    </div>
@endif
