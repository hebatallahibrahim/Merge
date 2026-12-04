<dialog
    x-data="{
        name: '',
        url: null,
        status: 'loading',
        async closePreview() {
            const dialog = this.$root;
            if (!dialog.open || dialog.hasAttribute('data-closing')) return;

            dialog.setAttribute('data-closing', '');
            const exit = dialog.getAnimations?.().find(animation => animation.animationName === 'profile-avatar-exit');
            if (exit) await exit.finished.catch(() => {});

            dialog.close();
            dialog.removeAttribute('data-closing');
        },
    }"
    x-on:open-profile-avatar.window="
        if ($event.detail.url) {
            name = $event.detail.name;
            url = $event.detail.url;
            status = 'loading';
            if (!$el.open) $el.showModal();
        }
    "
    x-on:close="url = null"
    x-on:cancel.prevent="closePreview()"
    x-on:click.self="closePreview()"
    aria-labelledby="profile-avatar-preview-name"
    class="profile-avatar-viewer"
>
    <div class="profile-avatar-viewer__header">
        <h2 id="profile-avatar-preview-name" x-text="name || 'Profile photo'"></h2>
        <button type="button" autofocus x-on:click="closePreview()" aria-label="Close profile photo">
            <x-filament::icon icon="heroicon-m-x-mark" />
        </button>
    </div>
    <div class="profile-avatar-viewer__stage">
        <img x-bind:src="url" x-bind:alt="name ? 'Profile photo of ' + name : 'Profile photo'"
            x-show="status === 'ready'" x-on:load="status = 'ready'" x-on:error="status = 'failed'" decoding="async">
        <p role="status" x-show="status !== 'ready'"
            x-text="status === 'failed' ? 'This profile photo could not be loaded.' : 'Loading photo…'"></p>
    </div>
</dialog>
