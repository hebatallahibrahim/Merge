<x-filament-widgets::widget>
    <x-filament::section
        icon="heroicon-o-exclamation-triangle"
        icon-color="warning"
        heading="Provisional settings"
        description="Working defaults chosen so the system runs. Each needs confirming."
        collapsible
        persist-collapsed
        id="provisional-settings"
    >
        <div class="divide-y divide-gray-200 dark:divide-white/10">
            @foreach ($items as $item)
                <div class="py-3 first:pt-0 last:pb-0">
                    <p class="text-sm font-medium text-gray-950 dark:text-white">
                        {{ $item['title'] }}
                    </p>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        Currently: {{ $item['current'] }}
                    </p>
                    <p class="mt-0.5 text-sm text-warning-600 dark:text-warning-400">
                        Open: {{ $item['open'] }}
                    </p>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
