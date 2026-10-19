<div class="mt-auto border-t border-gray-200 px-2 py-3">
    <form method="POST" action="{{ filament()->getLogoutUrl() }}">
        @csrf
        <button type="submit"
            class="fi-sidebar-logout-btn flex w-full items-center justify-center lg:justify-start gap-x-3 rounded-lg px-3 py-2 text-sm font-medium text-red-500/90 hover:bg-gray-100 hover:text-danger-600 transition duration-75 outline-none">
            <x-filament::icon icon="heroicon-m-arrow-right-on-rectangle" class="h-5 w-5 shrink-0 text-red-500/90" />
            <span class="fi-sidebar-logout-label truncate">
                {{ __('filament-panels::layout.actions.logout.label') }}
            </span>
        </button>
    </form>
</div>
