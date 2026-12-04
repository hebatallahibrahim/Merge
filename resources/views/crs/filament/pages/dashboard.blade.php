<x-filament-panels::page class="dashboard-filters-page">
    @php($activeFilterCount = $this->activeFilters()->count())

    <div x-data="{
        desktopFiltersCollapsed: $persist(false).as(@js('dashboard.filters.collapsed.' . auth()->id())),
        topbarHeight: null,
        headerAnchor: null,
        mobileTop: 0,
        desktopSticky: false,
        reservedFilterHeight: 0,
        resizeObserver: null,
        init() {
            const topbar = document.querySelector('.fi-topbar-ctn');
            const page = this.$el.closest('.dashboard-filters-page');
            const heading = page?.querySelector('.fi-header-heading');
            const subheading = page?.querySelector('.fi-header-subheading');
            const mobileControl = this.$el.querySelector('[data-dashboard-mobile-filters]');
    
            const measure = () => {
                this.topbarHeight = topbar?.getBoundingClientRect().height ?? null;
                if (heading && mobileControl?.offsetHeight) {
                    const top = heading.getBoundingClientRect().top;
                    const bottom = (subheading ?? heading).getBoundingClientRect().bottom;
                    this.headerAnchor = window.scrollY + (top + bottom - mobileControl.offsetHeight) / 2;
                } else {
                    this.headerAnchor = null;
                }
                this.updatePosition();
            };
            this.$nextTick(measure);
            if ('ResizeObserver' in window) {
                this.resizeObserver = new ResizeObserver(measure);
                for (const element of [topbar, heading?.closest('.fi-header'), mobileControl]) {
                    if (element) this.resizeObserver.observe(element);
                }
            }
        },
        updatePosition() {
            this.mobileTop = Math.max(0, (this.headerAnchor ?? 0) - window.scrollY);
    
            const stickyTop = parseFloat(getComputedStyle(this.$el).top);
            const isSticky = window.matchMedia('(min-width: 48rem)').matches &&
                this.$el.getBoundingClientRect().top <= stickyTop + 1;
    
            if (isSticky && !this.desktopSticky) {
                this.reservedFilterHeight = this.desktopFiltersCollapsed ?
                    0 :
                    this.$refs.desktopFilterPanel.offsetHeight;
            } else if (!isSticky) {
                this.reservedFilterHeight = 0;
            }
    
            this.desktopSticky = isSticky;
        },
        destroy() {
            this.resizeObserver?.disconnect();
        },
    }" x-on:scroll.window.passive="updatePosition()" x-on:resize.window="updatePosition()"
        x-bind:data-desktop-sticky="desktopSticky ? 'true' : null"
        x-bind:style="{
            '--dashboard-topbar-height': topbarHeight === null ? '4rem' : topbarHeight + 'px',
            '--dashboard-mobile-filter-top': mobileTop + 'px',
            '--dashboard-filter-reserved-height': reservedFilterHeight + 'px',
        }"
        class="dashboard-filter-position fixed end-4 z-20 md:sticky md:end-auto md:self-start" role="region"
        aria-label="Dashboard filters">
        <div x-cloak
            class="relative hidden rounded-xl border border-gray-200 bg-[#fdfbf4] shadow-sm md:block dark:border-gray-700 dark:bg-gray-900">
            <div class="flex items-center gap-2 pe-2">
                <button type="button" aria-controls="dashboard-desktop-filter-fields"
                    x-bind:aria-expanded="!desktopFiltersCollapsed"
                    x-on:click="desktopFiltersCollapsed = !desktopFiltersCollapsed"
                    class="flex min-h-9 w-full cursor-pointer items-center gap-2 rounded-xl px-3 text-start text-sm text-gray-700 hover:bg-gray-950/5 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-600 dark:text-gray-200 dark:hover:bg-white/5">
                    <x-filament::icon icon="heroicon-m-funnel" class="size-4 shrink-0" />
                    <span class="font-medium">Filters</span>
                    <span class="text-xs text-gray-600 dark:text-gray-400">
                        {{ $activeFilterCount }} {{ $activeFilterCount === 1 ? 'filter' : 'filters' }} selected
                    </span>
                    <span class="ms-auto size-4 shrink-0">
                        <x-filament::icon icon="heroicon-m-chevron-down" wire:loading.remove
                            wire:target="filters,resetDashboardFilters"
                            class="size-4 transition-transform duration-150 motion-reduce:transition-none"
                            x-bind:class="{ 'rotate-180': !desktopFiltersCollapsed }" />
                        <span wire:loading wire:target="filters,resetDashboardFilters" role="status">
                            <x-filament::loading-indicator class="size-4" />
                            <span class="sr-only">Updating dashboard</span>
                        </span>
                    </span>
                </button>
                <span class="inline-flex shrink-0 rounded-lg focus-visible:outline-2 focus-visible:outline-primary-600"
                    @if ($activeFilterCount === 0) tabindex="0"
                        role="group"
                        aria-label="Reset filters is unavailable. No filters are applied."
                        x-tooltip="{
                            content: 'No filters applied',
                            theme: 'dashboard-filter-hint',
                            placement: 'top',
                            offset: [0, 5],
                            arrow: true,
                        }" @endif>
                    <x-filament::button type="button" size="xs" color="gray" icon="heroicon-m-arrow-path"
                        wire:click="resetDashboardFilters" wire:loading.attr="disabled"
                        wire:target="resetDashboardFilters" :disabled="$activeFilterCount === 0" :class="$activeFilterCount === 0 ? 'pointer-events-none' : ''">
                        Reset filters
                    </x-filament::button>
                </span>
            </div>

            <div id="dashboard-desktop-filter-fields" x-ref="desktopFilterPanel" x-show="!desktopFiltersCollapsed"
                x-collapse.duration.180ms x-bind:inert="desktopFiltersCollapsed">
                <div x-bind:class="desktopFiltersCollapsed ? 'opacity-0' : 'opacity-100'"
                    class="dashboard-desktop-filter-fields border-t border-gray-200 p-3 transition-opacity duration-150 ease-out motion-reduce:transition-none dark:border-gray-700">
                    {{ $this->getFiltersForm() }}
                </div>
            </div>
        </div>

        <div class="md:hidden" data-dashboard-mobile-filters>
            {{ $this->mobileFiltersAction }}
        </div>
    </div>

    {{ $this->content }}
</x-filament-panels::page>
