<div
    class="contents"
    x-data
    x-on:x-modal-opened.window="if ($event.detail.id === 'database-notifications') $wire.$refresh()"
    @if ($pollingInterval)
        wire:poll.{{ $pollingInterval }}="pollNotifications(document.getElementById('database-notifications')?.classList.contains('fi-modal-open') ?? false)"
    @endif
>
    @include('filament-notifications::database-notifications')
</div>
