<div
    wire:key="comment-reaction-{{ $comment->id }}"
    data-liked="{{ $comment->liked_by_viewer ? '1' : '0' }}"
    data-like-count="{{ $comment->likes_count }}"
    x-data="{
        commentId: @js($comment->id),
        savedLike: false,
        savedCount: 0,
        pendingLike: null,
        failed: false,
        observer: null,
        stopWatchingCommit: null,

        init() {
            this.readServerState();
            this.observer = new MutationObserver(() => this.readServerState());
            this.observer.observe(this.$root, { attributeFilter: ['data-liked', 'data-like-count'] });
        },

        destroy() {
            this.observer?.disconnect();
            this.stopWatchingCommit?.();
        },

        readServerState() {
            const { liked, likeCount } = this.$root.dataset;
            this.savedLike = liked === '1';
            this.savedCount = Number(likeCount);
        },

        get liked() {
            return this.pendingLike ?? this.savedLike;
        },

        get count() {
            return Math.max(0, this.savedCount + Number(this.liked) - Number(this.savedLike));
        },

        toggle() {
            if (this.pendingLike !== null) return;

            const root = this.$root;
            const wire = this.$wire;
            this.pendingLike = !this.savedLike;
            this.failed = false;
            const desired = this.pendingLike;

            this.stopWatchingCommit = Livewire.hook('commit', ({ component, commit, succeed, fail }) => {
                if (component.id !== wire.$id || !commit.calls.some(({ method, params }) =>
                    method === 'setCommentLike' && params[0] === this.commentId && params[1] === desired
                )) return;

                this.stopWatchingCommit();
                this.stopWatchingCommit = null;

                succeed(() => this.$nextTick(() => {
                    if (!root.isConnected) return;
                    this.readServerState();
                    this.pendingLike = null;
                }));
                fail(() => {
                    this.pendingLike = null;
                    this.failed = true;
                });
            });

            wire.setCommentLike(this.commentId, desired);
        },
    }"
    class="inline-flex flex-wrap items-center gap-1"
>
    <button
        type="button"
        x-on:click="toggle()"
        x-bind:aria-disabled="pendingLike !== null"
        x-bind:aria-pressed="liked"
        aria-label="Like {{ $isReply ? 'reply' : 'comment' }}"
        x-bind:class="liked
            ? 'bg-primary-50 text-primary-800 dark:bg-primary-900/40 dark:text-primary-300'
            : 'text-gray-600 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-white/10'"
        class="inline-flex min-h-8 items-center gap-1 rounded-md px-1.5 text-xs font-medium transition-colors focus-visible:ring-2 focus-visible:ring-primary-500"
    >
        <x-filament::icon icon="heroicon-m-hand-thumb-up" x-show="liked" x-cloak class="size-4" aria-hidden="true" />
        <x-filament::icon icon="heroicon-o-hand-thumb-up" x-show="!liked" x-cloak class="size-4" aria-hidden="true" />
        <span x-text="liked ? 'Liked' : 'Like'">{{ $comment->liked_by_viewer ? 'Liked' : 'Like' }}</span>
    </button>

    <button
        type="button"
        x-cloak
        x-show="count > 0"
        x-bind:disabled="pendingLike !== null"
        x-bind:aria-label="'View ' + count + (count === 1 ? ' like' : ' likes')"
        x-text="count.toLocaleString()"
        wire:click="openCommentLikes({{ $comment->id }})"
        aria-haspopup="dialog"
        class="min-h-8 rounded-md px-1.5 text-xs font-semibold tabular-nums text-gray-600 hover:bg-gray-100 focus-visible:ring-2 focus-visible:ring-primary-500 dark:text-gray-300 dark:hover:bg-white/10"
    ></button>

    <span x-cloak x-show="failed" role="status" class="text-xs text-danger-600 dark:text-danger-400">
        Couldn’t save your reaction. Try again.
    </span>
</div>
