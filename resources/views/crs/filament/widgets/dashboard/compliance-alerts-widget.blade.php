<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Needs attention</x-slot>
        <x-slot name="description">
            {{ $total }} {{ \Illuminate\Support\Str::plural('program', $total) }} with an objection, a hold, or
            an overdue report
        </x-slot>

        <div class="space-y-2">
            @forelse ($items as $item)
                @php $color = $item['priority'] <= 2 ? '#ef4444' : '#f59e0b'; @endphp

                <a href="{{ $item['url'] }}"
                    class="block rounded-lg bg-gray-50 px-3 py-2 transition hover:bg-gray-100 dark:bg-white/5 dark:hover:bg-white/10"
                    style="border-left: 4px solid {{ $color }};">
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-semibold text-gray-950 dark:text-white">
                                {{ $item['title'] }}</div>
                            <div class="truncate text-xs text-gray-500 dark:text-gray-400">
                                {{ $item['code'] ?: '—' }}@if ($item['country_name'])
                                    · {{ $item['country_name'] }}
                                @endif
                            </div>
                        </div>
                        <x-filament::icon icon="heroicon-m-arrow-top-right-on-square"
                            class="h-4 w-4 shrink-0 text-gray-400" />
                    </div>
                    <div class="mt-1 text-xs font-medium" style="color: {{ $color }};">
                        {{ implode(' · ', $item['reasons']) }}
                    </div>
                </a>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">Nothing needs attention right now.</p>
                @endforelse

                @if ($total > count($items))
                    <p class="pt-1 text-xs text-gray-500 dark:text-gray-400">
                        and {{ $total - count($items) }} more
                    </p>
                @endif
            </div>
        </x-filament::section>
    </x-filament-widgets::widget>
