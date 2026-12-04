<div wire:partial="explore-project-filters">
    @if ($getLivewire()->exploreFiltersReady)
        {!! $schema->toEmbeddedHtml() !!}
    @else
        <div x-intersect.once="$wire.loadExploreFilters()">
            <x-filament::button color="gray" size="sm" wire:click="loadExploreFilters"
                wire:loading.attr="disabled" wire:target="loadExploreFilters">
                Load filters
            </x-filament::button>
        </div>
    @endif
</div>
