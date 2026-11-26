@php
    $record = $getRecord();
    $completed = $record->completed_sections ?? 0;
    $total = $record->total_sections ?? 6;
    $percentage = $record->progress_percentage ?? 0;
@endphp

<div class="flex w-full items-center justify-between gap-6 px-6 border-r border-gray-200 dark:border-white/10">
    <!-- Section Count -->
    <span class="shrink-0 whitespace-nowrap text-sm text-gray-700 dark:text-gray-400">
        {{ $completed }} of {{ $total }} Sections
    </span>

    <!-- Progress Bar -->
    <div class="h-1.5 min-w-[120px] grow overflow-hidden rounded-full bg-amber-50 dark:bg-amber-950/40">
        <div class="h-full rounded-full bg-amber-600 transition-all duration-300 dark:bg-amber-500"
            style="width: {{ $percentage }}%;"></div>
    </div>

    <!-- Percentage -->
    <span class="shrink-0 whitespace-nowrap text-sm font-medium text-gray-700 dark:text-gray-300">
        {{ $percentage }}%
    </span>
</div>
