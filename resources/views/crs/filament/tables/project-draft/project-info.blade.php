@php
    $record = $getRecord();
    $title = $record->title ?? 'Untitled Project';
    $initials = strtoupper(substr($title, 0, 2));
    $country = $record->country ?? 'No Country Selected';
    $donateType = $record->donate_type ?? 'Cash';
@endphp

<div class="flex w-72 shrink-0 items-center gap-3 pr-6 border-r border-gray-200 dark:border-white/10">
    <!-- Avatar -->
    <div
        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-amber-50 text-sm font-bold text-amber-700 dark:bg-amber-500/10 dark:text-amber-400">
        {{ $initials }}
    </div>

    <!-- Title & Subtitle -->
    <div class="min-w-0 grow">
        <p class="truncate text-sm font-bold text-gray-900 dark:text-white" title="{{ $title }}">
            {{ $title }}
        </p>
        <p class="truncate text-xs text-gray-500 dark:text-gray-400">
            {{ $country }} - {{ $donateType }}
        </p>
    </div>
</div>
