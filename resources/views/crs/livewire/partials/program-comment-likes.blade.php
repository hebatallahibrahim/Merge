<dialog
    wire:key="comment-likes-{{ $likedComment->id }}"
    wire:ignore.self
    x-data
    x-init="$el.showModal()"
    x-on:close="$wire.closeCommentLikes()"
    x-on:click.self="$el.close()"
    aria-labelledby="comment-likes-title-{{ $this->getId() }}"
    class="pd-window-dialog m-auto w-[min(26rem,calc(100vw-2rem))] max-w-none rounded-2xl bg-white p-0 text-gray-950 shadow-xl backdrop:bg-black/50 dark:bg-gray-900 dark:text-white"
>
    <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3 dark:border-white/10">
        <h2 id="comment-likes-title-{{ $this->getId() }}" class="text-sm font-semibold">
            {{ $likedComment->isReply() ? 'Reply likes' : 'Comment likes' }}
        </h2>
        <button type="button" autofocus x-on:click="$el.closest('dialog').close()" aria-label="Close likes"
            class="grid size-9 place-items-center rounded-lg hover:bg-gray-100 focus-visible:ring-2 focus-visible:ring-primary-500 dark:hover:bg-white/10">
            <x-filament::icon icon="heroicon-m-x-mark" class="size-5" />
        </button>
    </div>

    <ul x-ref="likedUsers" class="max-h-[55dvh] divide-y divide-gray-100 overflow-y-auto px-4 dark:divide-white/10">
        @forelse ($commentLikes as $like)
            <li class="flex items-center gap-3 py-2.5">
                <x-crs.user-avatar :user="$like->user" previewable />
                <span class="break-words text-sm">{{ $like->user?->name ?? 'Unknown user' }}</span>
            </li>
        @empty
            <li class="py-5 text-sm text-gray-600 dark:text-gray-400">No likes yet.</li>
        @endforelse
    </ul>

    @if ($commentLikes->hasPages())
        <div class="border-t border-gray-200 px-4 py-3 dark:border-white/10"
            x-on:click.capture="if ($event.target.closest('button:enabled')) $refs.likedUsers.scrollTo({ top: 0 })">
            {{ $commentLikes->links(data: ['scrollTo' => false]) }}
        </div>
    @endif
</dialog>
