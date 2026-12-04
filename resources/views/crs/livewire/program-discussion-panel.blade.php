@php
    use Illuminate\Support\Number;
@endphp

<div class="pd-panel flex flex-col" wire:poll.visible.10s="checkForNew">
    <div class="pd-discussion-feed flex-1" data-discussion-feed>
        <div
            class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 pb-3 dark:border-white/10">
            <div>
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">Discussion</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    {{ $commentCount }} {{ \Illuminate\Support\Str::plural('comment', $commentCount) }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @php $isFollowing = $subscription?->isFollowing() ?? false; @endphp
                @php $isMuted = $subscription?->isMuted() ?? false; @endphp

                @if ($isFollowing)
                    <button type="button" wire:click="unfollow"
                        class="fi-btn fi-size-sm fi-btn-color-gray fi-btn-outline rounded-lg px-2.5 py-1.5 text-xs font-medium">
                        Unfollow
                    </button>
                @elseif (!$isMuted)
                    <button type="button" wire:click="follow"
                        class="fi-btn fi-size-sm fi-btn-color-primary rounded-lg px-2.5 py-1.5 text-xs font-medium">
                        Follow
                    </button>
                @endif

                @if ($isMuted)
                    <button type="button" wire:click="unmute"
                        class="fi-btn fi-size-sm rounded-lg px-2.5 py-1.5 text-xs font-medium">
                        Unmute
                    </button>
                @else
                    <button type="button" wire:click="mute"
                        class="fi-btn fi-size-sm fi-btn-color-gray fi-btn-outline rounded-lg px-2.5 py-1.5 text-xs font-medium">
                        Mute
                    </button>
                @endif
            </div>
        </div>

        <div class="space-y-4">
            <span class="sr-only" role="status">
                @if ($newCount > 0)
                    {{ $newCount }} new {{ \Illuminate\Support\Str::plural('comment', $newCount) }}
                @endif
            </span>
            @if ($newCount > 0)
                <button type="button" wire:click="showNew" wire:key="pd-new-pill"
                    wire:loading.attr="disabled" wire:target="showNew" class="pd-new-pill">
                    <x-filament::icon icon="heroicon-m-arrow-up" class="h-3.5 w-3.5" />
                    {{ $newCount }} new {{ \Illuminate\Support\Str::plural('comment', $newCount) }}
                </button>
            @endif
            @if (in_array($focusState, ['deleted', 'missing'], true))
                <div x-data="{ show: true }" x-show="show" x-cloak role="status"
                    class="flex items-start justify-between gap-3 rounded-xl border border-amber-300/60 bg-amber-50 px-3 py-2.5 text-xs text-amber-900 dark:border-amber-400/30 dark:bg-amber-400/10 dark:text-amber-200">
                    <span class="flex items-start gap-2">
                        <x-filament::icon icon="heroicon-o-information-circle" class="mt-0.5 h-4 w-4 shrink-0" />
                        {{ $focusState === 'deleted'
                            ? 'The comment you were notified about has been deleted.'
                            : 'The comment you were notified about is no longer available.' }}
                    </span>
                    <button type="button" @click="show = false" aria-label="Dismiss"
                        class="shrink-0 rounded p-0.5 hover:bg-amber-100 dark:hover:bg-amber-400/20">
                        <x-filament::icon icon="heroicon-m-x-mark" class="h-4 w-4" />
                    </button>
                </div>
            @endif
            @forelse ($comments as $comment)
                @include('crs.livewire.partials.program-comment', [
                    'comment' => $comment,
                    'isReply' => false,
                ])
            @empty
                <div
                    class="rounded-xl border border-dashed border-gray-300 px-4 py-10 text-center text-sm text-gray-500 dark:border-white/15 dark:text-gray-400">
                    No comments yet. Start the discussion below.
                </div>
            @endforelse

            @if ($comments->hasPages())
                <div x-data x-on:click.capture="
                    if ($event.target.closest('button:enabled')) {
                        window.pdDiscussionScroller($el)?.scrollTo({ top: 0 });
                    }
                ">
                    {{ $comments->links(data: ['scrollTo' => false]) }}
                </div>
            @endif
        </div>
    </div>

    @if ($focusCommentId !== null)
        <span hidden wire:key="pd-focus-{{ $focusCommentId }}" x-data
            x-init="$nextTick(() => window.pdFocusComment($el, @js($focusCommentId)))"></span>
    @endif

    <div class="pd-composer-bar" x-data="{
        open: true,
        key: 'pd-composer-open',
        hasDraft: @js(trim($body) !== '' || count($uploads) > 0),
    
        init() {
            try {
                const saved = localStorage.getItem(this.key);
                if (saved !== null) this.open = saved === '1';
            } catch (e) {}
    
            // never hide a draft the user has already started
            if (this.hasDraft) this.open = true;
    
            // registered after the initial value, so only real user toggles are saved
            this.$watch('open', (v) => {
                try { localStorage.setItem(this.key, v ? '1' : '0'); } catch (e) {}
            });
        },
    
        toggle() {
            this.open = !this.open;
            if (this.open) {
                this.$nextTick(() => this.$root.querySelector('.pd-composer-toggle + div textarea')?.focus({ preventScroll: true }));
            }
        },
    }">

        @foreach ($rejectedReplies as $draftId => $draft)
            <div wire:key="rejected-reply-{{ $draftId }}" x-data="{
                copied: false,
                copyError: '',
                copyTimeout: null,
                destroy() {
                    clearTimeout(this.copyTimeout);
                },
                showCopied() {
                    this.copied = true;
                    this.copyTimeout = setTimeout(() => { this.copied = false }, 2000);
                },
                async copyReply() {
                    const draft = this.$refs.replyDraft;
                    clearTimeout(this.copyTimeout);
                    this.copied = false;
                    this.copyError = '';

                    try {
                        await navigator.clipboard.writeText(draft.value);
                        this.showCopied();
                        return;
                    } catch {
                        draft.focus();
                        draft.select();
                        draft.setSelectionRange(0, draft.value.length);
                    }

                    try {
                        if (document.execCommand('copy')) {
                            this.showCopied();
                            return;
                        }
                    } catch {}

                    this.copyError = 'Text selected. Use your device’s copy command.';
                },
            }"
                class="mb-2 space-y-2 rounded-lg border border-gray-200 p-3 dark:border-white/10">
                <p role="alert" class="text-sm font-medium text-danger-600 dark:text-danger-400">
                    {{ $draft['message'] }}
                </p>
                @if (filled($draft['body']))
                    <label class="block text-xs">
                        Reply draft
                        <textarea readonly rows="2" x-ref="replyDraft" x-on:focus="$el.select()"
                            class="mt-1 w-full rounded-lg border border-gray-200 bg-transparent p-2 text-sm dark:border-white/10">{{ $draft['body'] }}</textarea>
                    </label>
                @endif
                @if ($draft['filenames'] !== [])
                    <p class="break-words text-xs">Files to reattach if you reuse this draft: {{ implode(', ', $draft['filenames']) }}</p>
                @endif
                <div class="flex flex-wrap justify-end gap-2">
                    @if (filled($draft['body']))
                        <button type="button" x-on:click="copyReply()"
                            class="fi-btn fi-size-sm fi-btn-color-gray fi-btn-outline rounded-lg px-2 py-1 text-xs font-medium">
                            <span x-text="copied ? 'Copied' : 'Copy reply'" aria-live="polite">Copy reply</span>
                        </button>
                    @endif
                    <button type="button" wire:click="discardRejectedReply({{ $draftId }})"
                        class="fi-btn fi-size-sm fi-btn-color-gray fi-btn-outline rounded-lg px-2 py-1 text-xs font-medium">
                        Discard reply
                    </button>
                </div>
                <p x-show="copyError" x-text="copyError" role="status" class="text-xs"></p>
            </div>
        @endforeach

        @if ($replyingToId === null && $editingId === null)
            <div wire:key="composer-main">
                <button type="button" class="pd-composer-toggle" @click="toggle()" :aria-expanded="open"
                    aria-controls="pd-composer-body-{{ $this->getId() }}">
                    <span class="flex items-center gap-2">
                        <x-filament::icon icon="heroicon-o-pencil-square" class="h-4 w-4" />
                        <span x-text="open ? 'Hide comment box' : 'Write a comment'"></span>
                    </span>
                    <x-filament::icon icon="heroicon-m-chevron-down" class="pd-composer-chevron h-4 w-4"
                        ::class="open ? '' : 'rotate-180'" />
                </button>

                {{-- x-show (not @if): the textarea stays in the DOM, so draft, uploads and mention state survive collapsing --}}
                <div id="pd-composer-body-{{ $this->getId() }}" x-show="open" x-cloak class="mt-2">
                    @include('crs.livewire.partials.program-comment-composer', [
                        'bodyModel' => 'body',
                        'uploadsModel' => 'uploads',
                        'uploads' => $uploads,
                        'submitMethod' => 'postComment',
                        'placeholder' => 'Write a comment...',
                        'removeMethod' => 'discardCommentAttachment',
                    ])
                </div>
            </div>
        @else
            @php($isEditing = $editingId !== null)

            <div wire:key="{{ $isEditing ? 'composer-editing' : 'composer-replying' }}"
                class="flex items-center justify-between gap-2 text-xs text-gray-500 dark:text-gray-400">
                <span class="flex items-center gap-1.5" role="status">
                    <x-filament::icon :icon="$isEditing ? 'heroicon-o-pencil-square' : 'heroicon-o-arrow-uturn-left'"
                        class="h-4 w-4 shrink-0" />
                    <span>{{ $isEditing ? 'Editing a message in the discussion.' : 'Replying in the thread below.' }} Your draft comment is kept.</span>
                </span>
                <button type="button" wire:click="{{ $isEditing ? 'cancelEdit' : 'cancelReply' }}"
                    @if ($isEditing) x-on:click="$wire.$cancelUpload('editUploads')" wire:loading.attr="disabled" wire:target="saveEdit" @endif
                    class="fi-btn fi-size-sm fi-btn-color-gray fi-btn-outline rounded-lg px-2 py-1 text-xs font-medium">
                    Cancel
                </button>
            </div>
        @endif
    </div>
    @if ($likedComment && $commentLikes)
        @include('crs.livewire.partials.program-comment-likes')
    @endif

    <x-filament-actions::modals />
</div>
