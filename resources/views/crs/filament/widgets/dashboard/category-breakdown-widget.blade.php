<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Projects by sector</x-slot>
        <x-slot name="description">Main categories, all non-draft projects</x-slot>

        <div class="space-y-3">
            @forelse ($rows as $row)
                <div>
                    <div class="flex items-baseline justify-between gap-3">
                        <span
                            class="truncate text-sm font-medium text-gray-950 dark:text-white">{{ $row['name'] }}</span>
                        <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400">
                            {{ number_format($row['programs']) }}
                            {{ \Illuminate\Support\Str::plural('project', $row['programs']) }}
                            · {{ number_format($row['beneficiaries']) }} beneficiaries
                        </span>
                    </div>
                    <div class="mt-1 h-2 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                        <div class="h-2 rounded-full"
                            style="width: {{ round(($row['programs'] / $max) * 100) }}%; background: #FFC200; opacity: {{ $selected && $selected !== $row['id'] ? '0.35' : '1' }};">
                        </div>
                    </div>
                </div>
            @empty
                <p class="text-sm text-gray-500 dark:text-gray-400">No projects yet.</p>
            @endforelse
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
