<x-filament-widgets::widget class="fi-widgets-guidance">
    <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">

        <!-- Section Header -->
        <div class="mb-6">
            <h2 class="text-xl font-bold tracking-tight text-gray-900 dark:text-white">
                Guidance
            </h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Follow these simple steps to navigate the system and complete your tasks efficiently.
            </p>
        </div>

        <!-- Guidance Steps List -->
        <div class="space-y-3">
            @foreach ($this->getSteps() as $step)
                <div
                    class="flex items-start gap-x-4 rounded-2xl bg-gray-50/80 p-4 transition-colors hover:bg-gray-100/60 dark:bg-white/5 dark:hover:bg-white/10">
                    <!-- Amber Badge -->
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-amber-400 text-sm font-bold text-gray-950 shadow-xs">
                        {{ $step['number'] }}
                    </div>

                    <!-- Step Content -->
                    <div class="pt-0.5">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">
                            {{ $step['title'] }}
                        </h3>
                        <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                            {{ $step['description'] }}
                        </p>
                    </div>
                </div>
            @endforeach
        </div>

    </div>
</x-filament-widgets::widget>
