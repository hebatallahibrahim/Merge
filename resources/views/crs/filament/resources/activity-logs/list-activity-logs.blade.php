<x-filament-panels::page>
    <div
        class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl shadow-sm overflow-hidden">

        {{-- Header Toolbar: Search (Left) + Tabs (Right) with Equal Height (h-11 / 44px) --}}
        <div
            class="p-4 sm:p-5 border-b border-gray-200 dark:border-gray-800 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between bg-white dark:bg-gray-900">

            {{-- 1. Expanded Search Bar --}}
            <div class="w-full lg:max-w-xl lg:flex-1">
                <div
                    class="flex items-center h-10 overflow-hidden bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl shadow-xs focus-within:border-amber-500 focus-within:ring-2 focus-within:ring-amber-500/20 transition-all">

                    {{-- Soft Gray Icon Box --}}
                    <div
                        class="flex items-center justify-center h-full bg-gray-50 dark:bg-gray-800/80 px-4 text-gray-400 border-r border-gray-100 dark:border-gray-700/60 shrink-0">
                        <x-heroicon-m-magnifying-glass class="w-4 h-4 text-slate-400" />
                    </div>

                    {{-- Input Field --}}
                    <input type="search" wire:model.live.debounce.500ms="tableSearch"
                        placeholder="Search for any projects"
                        class="w-full h-full bg-white dark:bg-gray-900 px-4 text-sm text-gray-800 dark:text-gray-100 placeholder-slate-400 border-0 outline-none focus:outline-none focus:ring-0 focus:border-0" />

                </div>
            </div>

            {{-- 2. Equal-Height Segmented Tabs --}}
            @if (count($tabs = $this->getTabs()))
                <div class="w-full lg:w-auto overflow-x-auto pb-1 lg:pb-0 scrollbar-none">
                    <div
                        class="inline-flex h-11 min-w-full sm:min-w-0 items-center p-1 bg-gray-100 dark:bg-gray-800/80 rounded-xl border border-gray-200/80 dark:border-gray-700/80 gap-1.5">
                        @foreach ($tabs as $tabKey => $tab)
                            @php
                                $isSelected =
                                    $activeTab === (string) $tabKey || ($activeTab === null && $tabKey === 'all');
                            @endphp
                            <button type="button" wire:click="$set('activeTab', '{{ $tabKey }}')"
                                class="flex-1 sm:flex-none h-full inline-flex items-center justify-center text-center px-4 text-sm font-medium rounded-lg transition-all duration-150 shrink-0 {{ $isSelected ? 'bg-white dark:bg-gray-700 text-amber-600 dark:text-amber-400 shadow-xs font-semibold' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200' }}">
                                {{ $tab->getLabel() }}
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

        </div>

        {{-- 3. Table Content --}}
        <div>
            {{ $this->table }}
        </div>

    </div>
</x-filament-panels::page>
