@php
    use Illuminate\Support\Str;

    $isDeleted = $comment->trashed() && $comment->deleted_at !== null;
    $isAuthor = auth()->id() === $comment->user_id;
    $isEditing = ($editingId ?? null) === $comment->id;
    $isFocused = isset($focusCommentId) && $focusCommentId === $comment->id;
    $authorName = $comment->author?->name ?? 'Unknown';

@endphp

<div id="comment-{{ $comment->id }}" wire:key="comment-{{ $comment->id }}"
    class="{{ $isReply ? 'pd-reply' : 'pd-comment' }} {{ $isFocused ? 'pd-comment--focused' : '' }}">
    {{-- ── Soft-deleted placeholder ───────────────────────────────────────── --}}
    @if ($isDeleted)
        <div class="flex items-center gap-2 py-2 text-xs italic text-gray-400 dark:text-gray-600">
            <x-filament::icon icon="heroicon-o-trash" class="h-4 w-4 shrink-0" />
            This comment was deleted.
        </div>

        {{-- ── Live comment ────────────────────────────────────────────────────── --}}
    @else
        <div class="flex gap-3">
            {{-- Avatar --}}
            <x-crs.user-avatar :user="$comment->author" previewable />

            <div class="min-w-0 flex-1">
                {{-- Header: author + timestamp + edited tag --}}
                <div class="mb-1 flex flex-wrap items-baseline gap-2">
                    <span class="text-sm font-semibold text-gray-900 dark:text-white">
                        {{ $authorName }}
                    </span>
                    <span class="text-xs text-gray-400 dark:text-gray-500"
                        title="{{ $comment->created_at->toDateTimeString() }}">
                        {{ $comment->created_at->diffForHumans() }}
                    </span>
                    @if ($comment->edited_at)
                        <span class="text-xs italic text-gray-400 dark:text-gray-500">(edited)</span>
                    @endif
                </div>

                {{-- ── Edit mode ─────────────────────────────────────────── --}}
                @if ($isEditing)
                    <div wire:key="edit-composer-{{ $comment->id }}"
                        class="pd-composer mt-2 rounded-xl border border-primary-300 bg-white p-3 dark:border-primary-700/50 dark:bg-gray-900">
                        <div class="mb-2 flex items-center gap-1.5 text-xs font-semibold text-gray-700 dark:text-gray-200">
                            <x-filament::icon icon="heroicon-o-pencil-square" class="h-4 w-4 shrink-0" />
                            {{ $isReply ? 'Editing reply' : 'Editing comment' }}
                        </div>
                        @if ($comment->attachments->isNotEmpty())
                            <ul class="mb-3 space-y-1" aria-label="Existing attachments">
                                @foreach ($comment->attachments as $attachment)
                                    @php
                                        $pendingRemoval = in_array($attachment->id, $removedEditAttachmentIds, true);
                                    @endphp
                                    <li wire:key="edit-attachment-{{ $attachment->id }}"
                                        class="flex items-center gap-2 rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs dark:border-white/10">
                                        <x-filament::icon icon="heroicon-o-paper-clip" class="h-4 w-4 shrink-0 text-gray-400" />
                                        <div class="min-w-0 flex-1">
                                            <span class="block truncate font-medium text-gray-700 dark:text-gray-200"
                                                title="{{ $attachment->original_name }}">{{ $attachment->original_name }}</span>
                                            @if ($pendingRemoval)
                                                <span class="text-gray-500 dark:text-gray-400">Removes on save</span>
                                            @endif
                                        </div>
                                        <button type="button" wire:click="toggleEditAttachmentRemoval({{ $attachment->id }})"
                                            wire:loading.attr="disabled" wire:target="toggleEditAttachmentRemoval, saveEdit"
                                            aria-label="{{ $pendingRemoval ? 'Undo removal of ' : 'Remove ' }}{{ $attachment->original_name }}"
                                            class="shrink-0 rounded px-2 py-1 font-medium text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/10">
                                            {{ $pendingRemoval ? 'Undo' : 'Remove' }}
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @include('crs.livewire.partials.program-comment-composer', [
                            'bodyModel' => 'editBody',
                            'uploadsModel' => 'editUploads',
                            'uploads' => $editUploads,
                            'submitMethod' => 'saveEdit',
                            'submitLabel' => 'Save changes',
                            'submittingLabel' => 'Saving…',
                            'submitIcon' => 'heroicon-m-check',
                            'cancelMethod' => 'cancelEdit',
                            'placeholder' => $isReply ? 'Edit your reply…' : 'Edit your comment…',
                            'removeMethod' => 'discardEditAttachment',
                        ])
                    </div>

                    {{-- ── Normal body ───────────────────────────────────────── --}}
                @else
                    <div class="pd-comment-body prose prose-sm max-w-none text-sm text-gray-700 dark:text-gray-300">
                        {!! $parser->render($comment->body, $mentionUsers) !!}
                    </div>
                @endif

                {{-- ── Attachments ───────────────────────────────────────── --}}
                @if (!$isEditing && $comment->attachments->isNotEmpty())
                    @php
                        $isImage = fn ($attachment) => $attachment->isImage();
                        $images = $comment->attachments->filter($isImage);
                        $files = $comment->attachments->reject($isImage);
                    @endphp

                    {{-- Image previews --}}
                    @if ($images->isNotEmpty())
                        <div class="mt-2 flex flex-wrap items-start gap-2">
                            @foreach ($images as $image)
                                <div wire:key="att-img-{{ $image->id }}" x-data="{ open: false }"
                                    class="group relative w-20 shrink-0 overflow-hidden rounded-lg border border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-white/5">

                                    {{-- Thumbnail: opens the viewer (not a link, so it never downloads) --}}
                                    <button type="button" @click="open = true"
                                        title="View {{ $image->original_name }}" class="block w-full cursor-zoom-in">
                                        <img src="{{ $image->previewUrl() }}" alt="{{ $image->original_name }}"
                                            loading="lazy" class="block h-auto w-full">
                                    </button>
                                    <p class="px-1.5 py-1 text-center text-xs text-gray-500 dark:text-gray-400">Image</p>

                                    {{-- Download button (the only way to download) --}}
                                    <a href="{{ $image->downloadUrl() }}" download="{{ $image->original_name }}"
                                        title="Download" aria-label="Download {{ $image->original_name }}"
                                        class="absolute right-1 top-1 grid h-6 w-6 place-items-center rounded-md bg-black/60 text-white opacity-0 transition hover:bg-black/80 focus:opacity-100 group-hover:opacity-100 [@media(hover:none)]:opacity-100">
                                        <x-filament::icon icon="heroicon-m-arrow-down-tray" class="h-3.5 w-3.5" />
                                    </a>

                                    {{-- Large viewer, teleported to <body> so the window's overflow/transform can't clip it --}}
                                    <template x-teleport="body">
                                        <div x-show="open" x-cloak x-transition.opacity.duration.150ms
                                            @keydown.escape.window="open = false" @click.self="open = false"
                                            class="fixed inset-0 flex items-center justify-center bg-black/80 p-4"
                                            style="z-index: 100;" role="dialog" aria-modal="true"
                                            aria-label="{{ $image->original_name }}">

                                            <img x-bind:src="open ? $el.dataset.previewUrl : null"
                                                data-preview-url="{{ $image->previewUrl() }}" alt="{{ $image->original_name }}"
                                                class="max-h-[88vh] max-w-[94vw] rounded-lg object-contain shadow-2xl">

                                            <div class="absolute right-4 top-4 flex items-center gap-2">
                                                <a href="{{ $image->downloadUrl() }}"
                                                    download="{{ $image->original_name }}" title="Download"
                                                    class="grid h-9 w-9 place-items-center rounded-lg bg-white/10 text-white transition hover:bg-white/20">
                                                    <x-filament::icon icon="heroicon-m-arrow-down-tray"
                                                        class="h-5 w-5" />
                                                </a>
                                                <button type="button" @click="open = false" title="Close"
                                                    aria-label="Close"
                                                    class="grid h-9 w-9 place-items-center rounded-lg bg-white/10 text-white transition hover:bg-white/20">
                                                    <x-filament::icon icon="heroicon-m-x-mark" class="h-5 w-5" />
                                                </button>
                                            </div>

                                            <p
                                                class="absolute bottom-4 left-1/2 max-w-[90vw] -translate-x-1/2 truncate rounded-md bg-black/50 px-3 py-1 text-xs text-white">
                                                {{ $image->original_name }}
                                            </p>
                                        </div>
                                    </template>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    {{-- Other files --}}
                    @if ($files->isNotEmpty())
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach ($files as $attachment)
                                @include('crs.livewire.partials.program-comment-attachment', ['attachment' => $attachment])
                            @endforeach
                        </div>
                    @endif
                @endif

                {{-- ── Actions row ───────────────────────────────────────── --}}
                @if (!$isEditing)
                    <div class="mt-1.5 flex flex-wrap items-center gap-3">
                        <div class="inline-flex items-center gap-1">
                            <button type="button"
                                wire:click="setCommentLike({{ $comment->id }}, {{ $comment->liked_by_viewer ? 'false' : 'true' }})"
                                wire:loading.attr="disabled" wire:target="setCommentLike({{ $comment->id }}, {{ $comment->liked_by_viewer ? 'false' : 'true' }})"
                                aria-label="Like {{ $isReply ? 'reply' : 'comment' }}"
                                aria-pressed="{{ $comment->liked_by_viewer ? 'true' : 'false' }}"
                                @class([
                                    'inline-flex min-h-8 items-center gap-1 rounded-md px-1.5 text-xs font-medium transition-colors focus-visible:ring-2 focus-visible:ring-primary-500',
                                    'bg-primary-50 text-primary-800 dark:bg-primary-900/40 dark:text-primary-300' => $comment->liked_by_viewer,
                                    'text-gray-600 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-white/10' => ! $comment->liked_by_viewer,
                                ])>
                                <x-filament::icon :icon="$comment->liked_by_viewer ? 'heroicon-m-hand-thumb-up' : 'heroicon-o-hand-thumb-up'"
                                    class="size-4" aria-hidden="true" />
                                <span>{{ $comment->liked_by_viewer ? 'Liked' : 'Like' }}</span>
                            </button>

                            @if ($comment->likes_count > 0)
                                <button type="button" wire:click="openCommentLikes({{ $comment->id }})"
                                    aria-label="View {{ $comment->likes_count }} {{ Str::plural('like', $comment->likes_count) }}"
                                    aria-haspopup="dialog"
                                    class="min-h-8 rounded-md px-1.5 text-xs font-semibold tabular-nums text-gray-600 hover:bg-gray-100 focus-visible:ring-2 focus-visible:ring-primary-500 dark:text-gray-300 dark:hover:bg-white/10">
                                    {{ number_format($comment->likes_count) }}
                                </button>
                            @endif
                        </div>

                        {{-- Reply (top-level only) --}}
                        @if (!$isReply)
                            <button type="button" wire:click="startReply({{ $comment->id }})"
                                wire:loading.attr="disabled" wire:target="editUploads"
                                class="text-xs text-gray-400 transition hover:text-primary-600 dark:text-gray-500 dark:hover:text-primary-400">
                                Reply
                            </button>
                        @endif

                        {{-- Edit (author only) --}}
                        @if ($isAuthor)
                            <button type="button" wire:click="startEdit({{ $comment->id }})"
                                wire:loading.attr="disabled" wire:target="editUploads"
                                class="text-xs text-gray-400 transition hover:text-amber-600 dark:text-gray-500 dark:hover:text-amber-400">
                                Edit
                            </button>
                        @endif

                        {{-- Delete (author only) --}}
                        @if ($isAuthor)
                            <button type="button"
                                wire:click="mountAction('deleteComment', { commentId: {{ $comment->id }} })"
                                class="text-xs text-gray-400 transition hover:text-red-600 dark:text-gray-500 dark:hover:text-red-400">
                                Delete
                            </button>
                        @endif
                    </div>
                @endif

                {{-- ── Replies section (top-level only) ─────────────────── --}}
                @if (!$isReply)
                    @php
                        $replyCount = $comment->visible_replies_count;
                        $repliesLoaded = in_array($comment->id, $loadedReplyThreads, true);
                        $replies = $repliesLoaded && $comment->relationLoaded('replies') ? $comment->getRelation('replies') : [];
                    @endphp

                    <div wire:key="replies-{{ $comment->id }}" x-data="{ open: {{ $replyCount > 0 && ($focusParentId ?? null) === $comment->id ? 'true' : 'false' }} }"
                        @reply-posted.window="if (Number($event.detail.parentId) === {{ $comment->id }}) open = true"
                        x-on:discussion-thread-focused.window="if ($event.detail.panelId === $wire.$id && Number($event.detail.parentId) === {{ $comment->id }}) open = true"
                        class="mt-3">

                        {{-- Toggle: always rendered, only hidden when there are no replies --}}
                        <button type="button" wire:key="replies-toggle-{{ $comment->id }}"
                            @click="open = !open; if (open && $refs.replies.dataset.loaded !== 'true') $wire.loadCommentReplies({{ $comment->id }})"
                            wire:loading.attr="disabled" wire:target="loadCommentReplies({{ $comment->id }})"
                            x-bind:aria-expanded="open"
                            class="{{ $replyCount ? 'inline-flex' : 'hidden' }} mb-2 items-center gap-1 text-xs font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400 dark:hover:text-primary-300">
                            <x-filament::icon icon="heroicon-o-chat-bubble-left-ellipsis" class="h-3.5 w-3.5" />
                            <span x-text="open ? 'Hide' : 'Show'"></span>
                            <span>{{ $replyCount }} {{ Str::plural('reply', $replyCount) }}</span>
                            <x-filament::icon icon="heroicon-o-chevron-down"
                                class="h-3 w-3 transition-transform duration-200" ::class="open ? 'rotate-180' : ''" />
                        </button>

                        {{-- Replies list --}}
                        <div wire:key="replies-list-{{ $comment->id }}" x-ref="replies" data-loaded="{{ $repliesLoaded ? 'true' : 'false' }}" x-show="open"
                            x-transition:enter="transition-opacity duration-200 ease-out motion-reduce:transition-none"
                            x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                            x-transition:leave="transition-opacity duration-150 ease-in motion-reduce:transition-none"
                            x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                            class="space-y-2 border-l-2 border-gray-100 pl-4 dark:border-white/10">
                            <span wire:loading wire:target="loadCommentReplies({{ $comment->id }})"
                                class="text-xs text-gray-500" role="status">Loading replies…</span>
                            @foreach ($replies as $reply)
                                @include('crs.livewire.partials.program-comment', [
                                    'comment' => $reply,
                                    'isReply' => true,
                                ])
                            @endforeach
                        </div>

                        {{-- Inline reply composer --}}
                        @if (isset($replyingToId) && $replyingToId === $comment->id)
                            <div wire:key="reply-composer-{{ $comment->id }}"
                                class="mt-3 border-l-2 border-primary-200 pl-4 dark:border-primary-700/40">
                                @include('crs.livewire.partials.program-comment-composer', [
                                    'bodyModel' => 'replyBody',
                                    'uploadsModel' => 'replyUploads',
                                    'uploads' => $replyUploads ?? [],
                                    'submitMethod' => 'postReply',
                                    'placeholder' => 'Write a reply…',
                                    'removeMethod' => 'discardReplyAttachment',
                                ])
                                <div class="mt-1.5 flex justify-end">
                                    <button type="button" wire:click="cancelReply"
                                        class="fi-btn fi-size-sm fi-btn-color-gray fi-btn-outline rounded-lg px-2 py-1 text-xs font-medium">
                                        Cancel
                                    </button>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif

            </div>{{-- /flex-1 --}}
        </div>{{-- /flex gap-3 --}}
    @endif
</div>
