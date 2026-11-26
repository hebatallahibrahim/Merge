<dialog
    x-data="{ name: '', url: null, failed: false }"
    x-on:open-profile-avatar.window="
        if ($event.detail.url) {
            name = $event.detail.name;
            url = $event.detail.url;
            failed = false;
            if (!$el.open) $el.showModal();
        }
    "
    x-on:close="url = null"
    x-on:click.self="$el.close()"
    aria-labelledby="profile-avatar-preview-name"
    class="m-auto w-[min(56rem,calc(100vw-2rem))] max-w-none rounded-2xl bg-white p-0 text-gray-950 shadow-xl backdrop:bg-black/60 dark:bg-gray-900 dark:text-white"
>
    <div class="flex items-center justify-between gap-3 border-b border-gray-200 px-4 py-3 dark:border-white/10">
        <h2 id="profile-avatar-preview-name" x-text="name" class="text-sm font-semibold"></h2>
        <button type="button" autofocus x-on:click="$el.closest('dialog').close()" aria-label="Close profile photo"
            class="grid size-9 shrink-0 place-items-center rounded-lg hover:bg-gray-100 focus-visible:ring-2 focus-visible:ring-primary-500 dark:hover:bg-white/10">
            <x-filament::icon icon="heroicon-m-x-mark" class="size-5" />
        </button>
    </div>
    <div class="grid place-items-center p-4">
        <img x-bind:src="url" x-bind:alt="'Profile photo of ' + name" x-show="url && !failed"
            x-on:error="failed = true"
            class="h-auto max-h-[78dvh] max-w-full rounded-lg object-contain">
        <p role="status" x-show="failed" class="p-4 text-sm text-gray-600 dark:text-gray-300">
            This profile photo could not be loaded.
        </p>
    </div>
</dialog>
