@php
    $user = $getRecord();
    $action = $getTable()->getRecordAction($user);
@endphp

<div class="flex items-center gap-2.5 px-3 py-2">
    <x-crs.user-avatar :user="$user" previewable />
    @if ($action)
        <button type="button" wire:click.stop="mountTableAction(@js($action), @js($user->getKey()))"
            class="rounded text-start text-sm font-medium focus-visible:outline-2 focus-visible:outline-primary-600">
            {{ $user->name }}
        </button>
    @else
        <span class="text-sm font-medium">{{ $user->name }}</span>
    @endif
</div>
