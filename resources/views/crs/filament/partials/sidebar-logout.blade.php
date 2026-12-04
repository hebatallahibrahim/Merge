<div class="fi-sidebar-footer fi-sidebar-footer-actions mt-auto border-t border-gray-200 py-2 dark:border-white/10">
    <a href="https://drive.google.com/drive/folders/1tEVO6UjKy-q7zY9H84dhTyYE1RhrZ39M"
        target="_blank" rel="noopener noreferrer"
        title="System Tutorial Videos (opens in a new tab)"
        aria-label="System Tutorial Videos (opens in a new tab)"
        class="fi-sidebar-footer-item flex w-full items-center gap-x-3 text-gray-700 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-amber-700 dark:text-gray-200 dark:hover:bg-white/5">
        <x-filament::icon icon="heroicon-o-question-mark-circle" class="fi-sidebar-footer-icon shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" />
        <span class="fi-sidebar-footer-label truncate">System Tutorial Videos</span>
    </a>

    <form method="POST" action="{{ filament()->getLogoutUrl() }}">
        @csrf
        <button type="submit"
            class="fi-sidebar-footer-item flex w-full items-center gap-x-3 text-red-500/90 hover:bg-gray-100 hover:text-danger-600 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-amber-700 dark:text-gray-200 dark:hover:bg-white/5 dark:hover:text-danger-400">

            <x-filament::icon icon="heroicon-o-arrow-right-on-rectangle" class="fi-sidebar-footer-icon shrink-0 text-red-500/90" aria-hidden="true" />

            <span class="fi-sidebar-footer-label truncate">
                {{ __('filament-panels::layout.actions.logout.label') ?? 'Logout Account' }}
            </span>
        </button>
    </form>
</div>
