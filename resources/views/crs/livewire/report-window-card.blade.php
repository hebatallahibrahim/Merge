{{-- resources/views/livewire/report-window-card.blade.php --}}
@php
    $rwId = (string) ($windowData['id'] ?? $this->getId());
@endphp

<x-crs.window :id="$rwId" :title="$windowData['title'] ?? 'Report'" :width="780" :height="520">
    {{ $this->table }}

    {{-- Custom window-level horizontal scrollbar --}}
    <div class="sticky-hscroll2" x-ref="hbar" wire:ignore style="display: none;">
        <div x-ref="hinner"></div>
    </div>
</x-crs.window>
