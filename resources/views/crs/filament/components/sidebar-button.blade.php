<div class="fi-sidebar-item relative flex flex-col gap-y-1" x-data="{
    // Single source of truth: the data-sidebar-pinned attribute on <html>.
    isPinned: document.documentElement.hasAttribute('data-sidebar-pinned'),
    observer: null,

    sync() {
        this.isPinned = document.documentElement.hasAttribute('data-sidebar-pinned');
    },

    init() {
        // Follow the attribute live: covers SPA navigation (Livewire may reset
        // <html> attributes, then the head script re-applies them), other tabs, etc.
        this.observer = new MutationObserver(() => this.sync());
        this.observer.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['data-sidebar-pinned'],
        });
        this.sync();
    },

    destroy() {
        this.observer?.disconnect();
    },

    toggle() {
        const pinned = !document.documentElement.hasAttribute('data-sidebar-pinned');
        try { localStorage.setItem('filament_sidebar_pinned', pinned); } catch (e) {}
        document.documentElement.toggleAttribute('data-sidebar-pinned', pinned);
        this.isPinned = pinned;
    }
}">
    <button type="button" data-sidebar-pin-toggle x-on:click="toggle()"
        @if (filament()->isSidebarCollapsibleOnDesktop()) x-data="{ tooltip: false }"
                x-effect="
                    tooltip = document.querySelector('.fi-sidebar:hover') || document.documentElement.hasAttribute('data-sidebar-pinned')
                        ? false
                        : {
                              content: 'Toggle Menu',
                              placement: document.dir === 'rtl' ? 'left' : 'right',
                              theme: $store.theme,
                          }
                "
                x-tooltip.html="tooltip" @endif
        class="fi-sidebar-item-button relative flex items-center justify-start rounded-lg px-2 py-2 outline-none transition duration-75 cursor-pointer hover:bg-gray-100 dark:hover:bg-white/5 text-gray-500 dark:text-gray-400"
        :class="{ 'bg-[var(--sb-active-bg)] !text-[var(--sb-active-text)]': isPinned }"
        :aria-pressed="isPinned.toString()" title="Toggle Menu">

        <!-- Hamburger Icon -->
        <x-filament::icon icon="heroicon-o-bars-3" class="fi-sidebar-item-icon h-6 w-6 shrink-0" />
    </button>
</div>
