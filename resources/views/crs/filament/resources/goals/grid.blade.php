<div class="p-4 sm:p-6">
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        @foreach ($records as $record)
            <div
                class="flex flex-col justify-between overflow-hidden rounded-2xl border border-gray-200/80 bg-gradient-to-b from-[#FFFDF0] via-white to-white shadow-xs transition dark:border-gray-800 dark:from-amber-950/20 dark:via-gray-900 dark:to-gray-900">
                <div>
                    <!-- Card Header (Seamless Warm Glow + Divider) -->
                    <div
                        class="flex items-center justify-between border-b border-gray-200/60 px-5 py-4 dark:border-gray-800">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white">
                            {{ $record->name }}
                        </h3>

                        <div class="flex items-center gap-x-2">
                            <!-- Delete Action Button -->
                            <button type="button" wire:click="mountTableAction('delete', '{{ $record->getKey() }}')"
                                class="flex h-9 w-9 items-center justify-center rounded-xl border border-gray-200/80 bg-white text-red-500 shadow-2xs hover:bg-red-50 dark:border-gray-700 dark:bg-gray-800 dark:hover:bg-red-950/30">
                                <x-heroicon-o-trash class="h-4 w-4 stroke-[1.8]" />
                            </button>

                            <!-- Edit Action Button -->
                            <button type="button" wire:click="mountTableAction('edit', '{{ $record->getKey() }}')"
                                class="flex h-9 w-9 items-center justify-center rounded-xl border border-gray-200/80 bg-white text-[#856800] shadow-2xs hover:bg-amber-50 dark:border-gray-700 dark:bg-gray-800 dark:text-amber-400 dark:hover:bg-amber-950/30">
                                <x-heroicon-o-pencil-square class="h-4 w-4 stroke-[1.8]" />
                            </button>
                        </div>
                    </div>

                    <!-- Description Body -->
                    <div class="p-5">
                        <p class="break-words line-clamp-3 text-sm leading-relaxed text-gray-600 dark:text-gray-400">
                            {{ $record->description ?? 'No description yet' }}
                        </p>
                    </div>
                </div>

                <!-- Footer: Target Date -->
                <div
                    class="flex items-center gap-x-2 px-5 pb-5 pt-0 text-sm font-medium text-gray-600 dark:text-gray-400">
                    <x-heroicon-o-calendar class="h-5 w-5 text-gray-500" />
                    <span>{{ \Carbon\Carbon::parse($record->created_at)->format('d F , Y') }}</span>
                </div>
            </div>
        @endforeach
    </div>
</div>
