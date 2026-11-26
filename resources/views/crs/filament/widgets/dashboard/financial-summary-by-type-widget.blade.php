<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Cash vs In-kind</x-slot>
        <x-slot name="description">All non-draft programs</x-slot>

        @forelse ($rows as $row)
            <div
                class="flex items-start justify-between gap-3 py-2 {{ !$loop->last ? 'border-b border-gray-200 dark:border-white/10' : '' }}">
                <div>
                    <div class="text-sm font-semibold text-gray-950 dark:text-white">{{ $row['type'] }}</div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">
                        {{ number_format($row['programs']) }}
                        {{ \Illuminate\Support\Str::plural('program', $row['programs']) }}
                    </div>
                </div>
                <div class="text-right">
                    <div class="text-sm font-semibold text-gray-950 dark:text-white">${{ number_format($row['award']) }}
                    </div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">
                        completed {{ $row['completed'] === null ? '—' : '$' . number_format($row['completed']) }}
                    </div>
                </div>
            </div>
        @empty
            <p class="text-sm text-gray-500 dark:text-gray-400">No financial data yet.</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
