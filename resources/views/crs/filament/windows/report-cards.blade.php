<div wire:partial="open-window-cards" @class(['fixed inset-0 pointer-events-none z-40 overflow-hidden' => $overlay ?? false])>
    @foreach ($openReportWindows as $windowData)
        <div class="pointer-events-auto" wire:key="{{ $windowData['id'] }}" data-rw-card>
            @livewire(\App\Crs\Livewire\ReportWindowCard::class, ['windowData' => $windowData], key($windowData['id']))
        </div>
    @endforeach
</div>
