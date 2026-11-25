<x-filament-panels::page>
    <form wire:submit="generate" class="grid gap-y-6">
        {{ $this->form }}

        <div>
            <x-filament::button type="submit" icon="heroicon-o-play">
                Generate report
            </x-filament::button>
        </div>
    </form>

    @if ($generated)
        {{ $this->table }}
    @endif
</x-filament-panels::page>
