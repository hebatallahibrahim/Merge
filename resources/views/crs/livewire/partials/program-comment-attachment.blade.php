@php
    $kind = $attachment->previewKind();
    $extension = strtolower(pathinfo($attachment->original_name, PATHINFO_EXTENSION));
    $type = match ($kind) {
        'pdf' => 'PDF',
        'excel' => 'Excel',
        'video' => $attachment->mime_type === 'video/webm' ? 'WebM' : 'MP4',
        default => in_array($extension, ['doc', 'docx', 'xls', 'xlsx', 'csv', 'txt'], true) ? strtoupper($extension) : 'File',
    };
    $icon = match (true) {
        $kind === 'pdf' => 'heroicon-o-document-text',
        in_array($extension, ['xls', 'xlsx', 'csv'], true) => 'heroicon-o-table-cells',
        default => 'heroicon-o-document',
    };
    $name = $attachment->original_name;
    $size = \Illuminate\Support\Number::fileSize($attachment->size ?? 0, precision: 1);
@endphp

<div wire:key="comment-attachment-{{ $attachment->id }}"
    @if ($kind === 'video')
        x-data="{
            openVideo() {
                const viewer = this.$refs.viewer;
                const player = viewer.querySelector('video');
                viewer.showModal();
                player.src = player.dataset.previewUrl;
                player.play().catch(() => {});
            },
            stopVideo(viewer) {
                const player = viewer.querySelector('video');
                player.pause();
                player.removeAttribute('src');
                player.load();
            },
        }"
    @endif
    class="flex w-full max-w-80 items-center gap-3 rounded-xl border border-gray-200 bg-white p-2 dark:border-white/10 dark:bg-gray-900">
    @if ($kind === 'video')
        <button type="button" x-on:click="openVideo()"
            aria-label="Watch {{ $name }}"
            class="relative grid size-18 shrink-0 place-items-center overflow-hidden rounded-lg bg-gray-950 focus-visible:ring-2 focus-visible:ring-primary-500">
            <video wire:ignore data-preview-url="{{ $attachment->previewUrl() }}"
                x-intersect.once="$el.src = $el.dataset.previewUrl" preload="metadata" muted playsinline aria-hidden="true"
                class="pointer-events-none absolute inset-0 size-full object-cover"></video>
            <span class="relative grid size-8 place-items-center rounded-full bg-black/65 text-white">
                <x-filament::icon icon="heroicon-m-play" class="size-4" />
            </span>
        </button>

        <dialog x-ref="viewer" wire:ignore.self x-on:click.self="$el.close()" x-on:close="stopVideo($el)"
            aria-label="Watch {{ $name }}"
            class="pd-window-dialog pd-video-viewer m-auto w-[min(56rem,94vw)] max-w-none overflow-hidden rounded-2xl bg-gray-950 p-0 text-white shadow-2xl backdrop:bg-black/75">
            <div class="flex items-center justify-between gap-3 px-4 py-3">
                <p class="min-w-0 truncate text-sm font-medium" title="{{ $name }}">{{ $name }}</p>
                <a href="{{ $attachment->downloadUrl() }}" aria-label="Download {{ $name }}"
                    class="grid size-9 shrink-0 place-items-center rounded-lg hover:bg-white/10 focus-visible:ring-2">
                    <x-filament::icon icon="heroicon-o-arrow-down-tray" class="size-5" />
                </a>
                <button type="button" autofocus @click="$refs.viewer.close()" aria-label="Close video"
                    class="grid size-9 shrink-0 place-items-center rounded-lg hover:bg-white/10 focus-visible:ring-2">
                    <x-filament::icon icon="heroicon-m-x-mark" class="size-5" />
                </button>
            </div>
            <video wire:ignore data-preview-url="{{ $attachment->previewUrl() }}"
                controls playsinline preload="metadata" class="block max-h-[75dvh] w-full bg-black">
                Your browser does not support video playback. Download the file to watch it.
            </video>
        </dialog>
    @else
        <span @class([
            'grid size-10 shrink-0 place-items-center rounded-lg',
            'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-300' => $kind === 'pdf',
            'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300' => $kind !== 'pdf',
        ])>
            <x-filament::icon :icon="$icon" class="size-5" />
        </span>
    @endif

    <div class="min-w-0 flex-1">
        <p class="truncate text-xs font-semibold text-gray-900 dark:text-white" title="{{ $name }}">{{ $name }}</p>
        <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
            <span class="rounded bg-gray-100 px-1.5 py-0.5 font-medium text-gray-700 dark:bg-white/10 dark:text-gray-200">{{ $type }}</span>
            <span>{{ $size }}</span>
        </div>
        @if (in_array($kind, ['pdf', 'excel'], true))
            <a
                href="{{ $attachment->viewerUrl() }}"
                @if ($kind === 'pdf')
                    x-data
                    data-inline-pdf="{{ $attachment->previewUrl() }}"
                    x-bind:href="window.matchMedia('(pointer: coarse)').matches ? $el.dataset.inlinePdf : @js($attachment->viewerUrl())"
                @endif
                target="_blank"
                rel="noopener noreferrer"
                class="mt-1 inline-block text-xs font-medium text-primary-700 hover:underline dark:text-primary-300"
            >Preview {{ $type }}</a>
        @endif
    </div>

    <a href="{{ $attachment->downloadUrl() }}" aria-label="Download {{ $name }}" title="Download"
        class="grid size-9 shrink-0 place-items-center rounded-lg text-gray-600 hover:bg-gray-100 focus-visible:ring-2 focus-visible:ring-primary-500 dark:text-gray-300 dark:hover:bg-white/10">
        <x-filament::icon icon="heroicon-o-arrow-down-tray" class="size-4" />
    </a>
</div>
