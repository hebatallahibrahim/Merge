{{-- resources/views/filament/components/success-modal.blade.php --}}
@props([
    'modalId' => 'record-created-modal',
    'title' => 'Created Successfully',
    'subtitle' => 'You can view it from the records list',
])

@teleport('body')
    <div wire:ignore>
        <x-filament::modal :id="$modalId" width="md" alignment="center" :close-button="true">
            <div class="py-4 text-center">
                <!-- Green Checkmark Badge -->
                <div
                    class="mx-auto mb-6 flex h-28 w-28 items-center justify-center rounded-full bg-emerald-50 dark:bg-emerald-950/40">
                    <div
                        class="flex h-20 w-20 items-center justify-center rounded-full bg-emerald-100 dark:bg-emerald-900/60">
                        <svg class="h-12 w-12 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke-width="2.5"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                        </svg>
                    </div>
                </div>

                <!-- Title & Subtitle -->
                <h2 class="text-2xl font-bold text-gray-900 dark:text-white">
                    {{ $title }}
                </h2>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    {{ $subtitle }}
                </p>

                <!-- Action Buttons -->
                <div class="mt-8 flex items-center justify-center gap-x-3">
                    <button type="button" x-on:click="$wire.redirectToRecord()"
                        class="inline-flex items-center justify-center gap-x-2 rounded-xl bg-amber-50/80 px-6 py-3 text-sm font-semibold text-amber-700 hover:bg-amber-100 transition dark:bg-amber-950/40 dark:text-amber-300">
                        <x-heroicon-m-eye class="h-4 w-4" />
                        View it
                    </button>

                    <button type="button" x-on:click="$wire.createAnotherOne()"
                        class="inline-flex items-center justify-center gap-x-2 rounded-xl bg-amber-400 px-6 py-3 text-sm font-semibold text-gray-950 hover:bg-amber-500 transition">
                        <x-heroicon-m-plus class="h-4 w-4" />
                        Create Another One
                    </button>
                </div>
            </div>
        </x-filament::modal>
    </div>
@endteleport
