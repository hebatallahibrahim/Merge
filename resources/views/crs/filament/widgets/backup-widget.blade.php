{{-- <x-filament-widgets::widget>
    <x-filament::section heading="Backup Manager">
        <div class="flex gap-3">
            {{ $this->runBackupAction }}
{{ $this->downloadBackupAction }}
        </div>
        <x-filament-actions::modals />
    </x-filament::section>
</x-filament-widgets::widget> --}}
<x-filament-widgets::widget
    x-data="{}"
    x-on:download-backup.window="window.open($event.detail.url, '_blank')"
>
    <x-filament::section heading="Backup Manager">
        <div class="flex gap-3">
            {{ $this->runBackupAction }}
            {{ $this->downloadBackupAction }}
        </div>
        <x-filament-actions::modals />
    </x-filament::section>
</x-filament-widgets::widget>