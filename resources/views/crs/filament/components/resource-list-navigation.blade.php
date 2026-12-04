@if ($layout === 'category-tree-tabs')
    @php
        $page = $getLivewire();
        $tabs = $page->getCachedTabs();
        $active = $tabs[$page->activeTab] ?? $tabs['all'];
        $categories = array_diff_key($tabs, ['all' => true]);
    @endphp

    <nav class="category-navigation" aria-label="Category views" x-data="{ search: '' }">
        <button type="button" @class(['category-navigation-all', 'is-active' => $active === $tabs['all']])
            aria-current="{{ $active === $tabs['all'] ? 'true' : 'false' }}"
            wire:click="$set('activeTab', 'all')">
            All <x-filament::badge color="warning">{{ $tabs['all']->getBadge() }}</x-filament::badge>
        </button>

        @if ($categories)
            <x-filament::dropdown placement="bottom" :flip="false" shift width="sm">
                <x-slot name="trigger">
                    <button type="button" @class(['category-navigation-picker', 'is-active' => $active !== $tabs['all']])>
                        <span>{{ $active === $tabs['all'] ? 'Browse categories' : $active->getLabel() }}</span>
                        @if ($active !== $tabs['all'])
                            <x-filament::badge color="warning">{{ $active->getBadge() }}</x-filament::badge>
                        @endif
                        <x-filament::icon icon="heroicon-m-chevron-down" class="size-4 shrink-0" />
                    </button>
                </x-slot>

                <div class="category-navigation-search">
                    <input type="search" placeholder="Search categories" aria-label="Search categories" x-model="search">
                </div>

                <div class="category-navigation-options">
                    @foreach ($categories as $key => $category)
                        <button type="button" class="category-navigation-option" wire:key="category-navigation-{{ $key }}"
                            aria-current="{{ $active === $category ? 'true' : 'false' }}"
                            x-show="@js(mb_strtolower($category->getLabel())).includes(search.trim().toLowerCase())"
                            x-on:click="close(); search = ''; $wire.$set('activeTab', @js($key))">
                            <span>{{ $category->getLabel() }}</span>
                            <x-filament::badge color="warning">{{ $category->getBadge() }}</x-filament::badge>
                        </button>
                    @endforeach
                    <p class="category-navigation-empty" x-cloak
                        x-show="!@js(array_values(array_map(fn ($category) => mb_strtolower($category->getLabel()), $categories))).some(label => label.includes(search.trim().toLowerCase()))">
                        No categories found.
                    </p>
                </div>
            </x-filament::dropdown>
        @endif
    </nav>
@else
    {!! $toEmbeddedHtml() !!}
@endif

@assets
    <style>
        .category-navigation {
            display: flex;
            align-items: stretch;
            gap: .5rem;
            width: fit-content;
            max-width: 100%;
            margin: 0 auto 1.5rem;
            border-bottom: 1px solid var(--color-gray-200);
        }

        .category-navigation > .fi-dropdown,
        .category-navigation .fi-dropdown-trigger { min-width: 0; }
        .category-navigation .fi-dropdown-panel {
            width: min(24rem, calc(100vw - 2rem));
            padding: .25rem;
            border-radius: .75rem;
            overflow: hidden;
        }

        .category-navigation-options {
            max-height: min(17rem, 50dvh);
            overflow-y: auto;
            scrollbar-gutter: auto;
            overscroll-behavior: contain;
            scrollbar-width: thin;
        }

        @media (hover: hover) {
            .category-navigation-options {
                scrollbar-color: transparent transparent;
                transition: scrollbar-color 160ms ease-in-out;
            }
            .category-navigation .fi-dropdown-panel:hover .category-navigation-options {
                scrollbar-color: var(--color-gray-400) transparent;
            }
        }

        .category-navigation .fi-dropdown-panel[style*="display: block"] {
            animation: category-navigation-open 160ms ease-out both;
        }

        @keyframes category-navigation-open {
            from { opacity: 0; translate: 0 -.25rem; }
            to { opacity: 1; translate: 0 0; }
        }

        @media (prefers-reduced-motion: reduce) {
            .category-navigation .fi-dropdown-panel[style*="display: block"] { animation: none; }
            .category-navigation .fi-dropdown-panel,
            .category-navigation-options,
            .category-navigation-picker .fi-icon { transition: none; }
        }

        .category-navigation-all, .category-navigation-picker, .category-navigation-option {
            display: flex;
            align-items: center;
            gap: .5rem;
            min-height: 2.75rem;
            padding: .5rem .75rem;
            font-size: .875rem;
            text-align: start;
            cursor: pointer;
        }

        .category-navigation-all, .category-navigation-picker {
            min-width: 0;
            border-radius: .625rem .625rem 0 0;
            border-bottom: 3px solid transparent;
            font-weight: 600;
        }

        .category-navigation-picker span:first-child { min-width: 0; overflow-wrap: anywhere; }
        .category-navigation .is-active { border-color: #eab308; background: #fffced; color: #856800; }
        .category-navigation-option {
            justify-content: space-between;
            width: 100%;
            border-radius: .375rem;
            overflow-wrap: anywhere;
        }
        .category-navigation :is(.fi-badge, .fi-icon) { flex-shrink: 0; }
        .category-navigation-picker .fi-icon { transition: rotate 160ms ease-out; }
        .category-navigation-picker[aria-expanded="true"] .fi-icon { rotate: 180deg; }
        .category-navigation-option[aria-current="true"],
        .category-navigation-option:hover { background: var(--color-gray-100); }
        .category-navigation button:focus-visible, .category-navigation input:focus-visible {
            outline: 2px solid var(--color-primary-500);
            outline-offset: -2px;
        }
        .category-navigation-search { padding: .375rem; background: white; }
        .category-navigation-search input { width: 100%; padding: .5rem; border: 1px solid var(--color-gray-200); border-radius: .375rem; }
        .category-navigation-empty { padding: .5rem .75rem; font-size: .875rem; }
        .dark .category-navigation { border-color: var(--color-gray-700); }
        .dark .category-navigation .is-active { background: rgb(120 53 15 / 25%); color: #fde047; }
        .dark .category-navigation-search { background: var(--color-gray-900); }
        .dark .category-navigation-search input { border-color: var(--color-gray-700); }
        .dark .category-navigation-option[aria-current="true"],
        .dark .category-navigation-option:hover { background: var(--color-gray-800); }

        .program-list-tabs.resource-list-tabs > .fi-tabs {
            display: flex;
            flex-wrap: nowrap;
            overflow-x: auto;
            overscroll-behavior-x: contain;
            scrollbar-width: thin;
        }
        .program-list-tabs.resource-list-tabs > .fi-tabs > .fi-tabs-item { flex: 1 0 max-content; }
        .program-list-tabs.resource-list-tabs .fi-tabs-item-label { white-space: nowrap; }
    </style>
@endassets
