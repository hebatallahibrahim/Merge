<?php

namespace App\Crs\Livewire;

use App\Crs\Models\ProgramComment;
use App\Crs\Models\Project;
use App\Crs\Services\ProgramDiscussion\CreateProgramComment;
use App\Crs\Services\ProgramDiscussion\DeleteProgramComment;
use App\Crs\Services\ProgramDiscussion\ManageProgramDiscussionSubscription;
use App\Crs\Services\ProgramDiscussion\MentionableUsers;
use App\Crs\Services\ProgramDiscussion\MentionParser;
use App\Crs\Services\ProgramDiscussion\SetProgramCommentLike;
use App\Crs\Services\ProgramDiscussion\UpdateProgramComment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;

class ProgramDiscussionPanel extends Component implements HasActions, HasSchemas
{

    use InteractsWithActions;
    use InteractsWithSchemas {
        InteractsWithSchemas::_finishUpload as private finishLivewireUpload;
    }
    use WithPagination;
    use WithoutUrlPagination;

    private const COMMENTS_PAGE = 'programCommentsPage';

    #[Locked]
    public int $programId;

    #[Locked]
    public ?int $focusCommentId = null;

    #[Locked]
    public ?int $commentLikesId = null;

    #[Locked]
    public array $loadedReplyThreads = [];

    private ?Project $resolvedProgram = null;

    /** none | found | deleted | missing */
    public string $focusState = 'none';

    /** Top-level comment whose thread must be expanded for the deep link */
    public ?int $focusParentId = null;

    /** Which field the open mention list belongs to: body | replyBody | editBody */
    public string $mentionTarget = '';
    public string $body = '';

    /** @var list<TemporaryUploadedFile> */
    public array $uploads = [];

    /** @var list<int> */
    public array $mentionedUserIds = [];

    /** @var list<array{id: int, name: string, email: string}> */
    public array $mentionResults = [];

    public ?int $replyingToId = null;

    public string $replyBody = '';

    /** @var list<TemporaryUploadedFile> */
    public array $replyUploads = [];

    /** @var array<int, array{message: string, body: string, filenames: list<string>}> */
    #[Locked]
    public array $rejectedReplies = [];

    #[Locked]
    public ?int $editingId = null;

    public string $editBody = '';

    /** @var list<TemporaryUploadedFile> */
    public array $editUploads = [];

    /** @var list<int> */
    #[Locked]
    public array $removedEditAttachmentIds = [];

    /** @var array<int, string> user id => display name, for mentions picked in this panel */
    public array $mentionMap = [];

    /** True once @all was picked from the list in this panel */
    public bool $allPicked = false;

    #[Locked]
    public int $seenLatestId = 0;

    #[Locked]
    public int $seenCount = 0;

    #[Locked]
    public string $seenLikeFingerprint = '';

    public int $newCount = 0;

    public function mount(): void
    {
        $program = $this->program();
        Gate::authorize('viewAny', [ProgramComment::class, $program]);
        app(ManageProgramDiscussionSubscription::class)->markRead($program, auth()->user());
        $this->syncBaseline();
        $this->resetPage(self::COMMENTS_PAGE);
        $this->resolveFocus();
    }

    private function resolveFocus(): void
    {
        if ($this->focusCommentId === null) {
            return;
        }

        // scoped to this program, so ids from other programs look exactly like "missing"
        $comment = ProgramComment::withTrashed()
            ->where('program_id', $this->programId)
            ->find($this->focusCommentId);

        $top = null;
        if ($comment !== null) {
            $top = $comment->parent_id === null
                ? $comment
                : ProgramComment::withTrashed()
                    ->where('program_id', $this->programId)
                    ->find($comment->parent_id);
        }

        if ($comment === null || $top === null) {
            $this->focusState = 'missing';
            $this->focusCommentId = null;

            return;
        }

        // a deleted top-level comment stays in the feed (as a placeholder) only while it has replies
        $topVisible = !$top->trashed() || $top->replies()->exists();

        if (!$topVisible) {
            $this->focusState = 'missing';
            $this->focusCommentId = null;

            return;
        }

        if ($comment->trashed() && $comment->parent_id !== null) {
            $this->focusState = 'deleted'; // nothing to highlight, show the notice
            $this->focusCommentId = null;
        } else {
            $this->focusState = 'found';
        }

        $this->focusParentId = $top->id;
        $this->rememberReplyThread($top->id);

        // jump to the page that contains the thread
        $newer = $this->feedQuery()
            ->where(function ($query) use ($top): void {
                $query->where('created_at', '>', $top->created_at)
                    ->orWhere(fn($tie) => $tie->where('created_at', $top->created_at)->where('id', '>', $top->id));
            })
            ->count();

        $perPage = max(1, (int) config('program-discussion.per_page'));
        $this->setPage((int) floor($newer / $perPage) + 1, self::COMMENTS_PAGE);
    }

    private function feedQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $bound = $this->seenLatestId;

        return ProgramComment::query()
            ->where('program_id', $this->programId)
            ->whereNull('parent_id')
            ->where('id', '<=', $bound)
            ->withTrashed()
            ->where(function ($query) use ($bound): void {
                $query->whereNull('deleted_at')
                    ->orWhereHas('replies', fn($r) => $r->where('id', '<=', $bound));
            });
    }

    private function canMentionAll(): bool
    {
        return auth()->user()?->can('Mention:All') ?? false;
    }

    // public function updatedBody(): void
    // {
    //     $this->refreshMentionResults($this->body);
    // }

    // public function updatedReplyBody(): void
    // {
    //     $this->refreshMentionResults($this->replyBody);
    // }

    public function selectMention(int $userId, string $name): void
    {
        if ($userId === 0) {
            if (!$this->canMentionAll()) {
                return;
            }
            $this->allPicked = true;
            $display = '@all ';
        } else {
            $name = \App\Crs\Models\User::query()->whereKey($userId)->value('name');
            if ($name === null) {
                return;
            }
            $this->mentionMap[$userId] = $name;
            $display = '@' . $name . ' ';
        }

        match ($this->mentionTarget) {
            'replyBody' => $this->replyBody = $this->replaceMentionQuery($this->replyBody, $display),
            'editBody' => $this->editBody = $this->replaceMentionQuery($this->editBody, $display),
            default => $this->body = $this->replaceMentionQuery($this->body, $display),
        };

        $this->mentionResults = [];
        $this->mentionTarget = '';
    }

    public function postComment(CreateProgramComment $creator): void
    {
        $program = $this->program();
        Gate::authorize('create', [ProgramComment::class, $program]);

        [$body, $ids] = $this->encodeMentions($this->body);

        $comment = $creator->handle($program, auth()->user(), $body, null, $ids, $this->uploads);

        $this->syncBaseline();
        $this->dispatch('program-comments-changed', programId: $this->programId);
        $this->resetComposer();
        $this->resetPage(self::COMMENTS_PAGE);
        $this->focusState = 'found';
        $this->focusCommentId = $comment->id;
        $this->focusParentId = $comment->id;
    }
    public function startReply(int $commentId): void
    {
        $comment = $this->findComment($commentId)->loadMissing('author');

        if ($this->editingId !== null) {
            $this->cancelEdit();
        }

        $this->replyingToId = $commentId;
        $this->replyBody = '';
        $this->replyUploads = [];
        $this->mentionResults = [];
        $this->mentionTarget = '';

        $author = $comment->author;

        if ($author && (int) $author->id !== (int) auth()->id() && !$comment->trashed()) {
            $this->mentionMap[$author->id] = $author->name;
            $this->replyBody = '@' . $author->name . ' ';
        }
    }

    public function cancelReply(): void
    {
        $this->replyingToId = null;
        $this->replyBody = '';
        $this->replyUploads = [];
        $this->mentionResults = [];
        $this->allPicked = false;
    }

    public function postReply(CreateProgramComment $creator): void
    {
        if ($this->replyingToId === null) {
            return;
        }

        $parentId = $this->replyingToId; // capture before cancelReply() resets it

        $program = $this->program();
        Gate::authorize('create', [ProgramComment::class, $program]);

        [$body, $ids] = $this->encodeMentions($this->replyBody);

        try {
            $reply = $creator->handle($program, auth()->user(), $body, $this->replyingToId, $ids, $this->replyUploads);
        } catch (ValidationException $exception) {
            $parentError = $exception->errors()['parent_id'][0] ?? null;
            if ($parentError !== null) {
                $this->rejectedReplies[] = [
                    'message' => $parentError,
                    'body' => $this->replyBody,
                    'filenames' => array_values(array_map(
                        fn (TemporaryUploadedFile $upload): string => $upload->getClientOriginalName(),
                        $this->replyUploads,
                    )),
                ];
                $this->cancelReply();
                $this->mentionedUserIds = [];

                return;
            }

            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $replyField = preg_replace('/^uploads(?=\.|$)/', 'replyUploads', $field);
                $errors[$replyField] = $messages;
            }

            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        $this->syncBaseline();
        $this->dispatch('program-comments-changed', programId: $this->programId);

        $this->cancelReply();
        $this->mentionedUserIds = [];

        $this->focusCommentId = $reply->id;
        $this->resolveFocus();
        $this->dispatch('reply-posted', parentId: $parentId);
    }

    public function discardRejectedReply(int $draftId): void
    {
        unset($this->rejectedReplies[$draftId]);
    }

    public function startEdit(int $commentId): void
    {
        $comment = $this->findComment($commentId);
        Gate::authorize('update', $comment);

        $this->cancelReply();
        $this->cancelEdit();
        $this->editingId = $comment->id;
        $this->editBody = $this->decodeMentions($comment->body);
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->editBody = '';
        $this->editUploads = [];
        $this->removedEditAttachmentIds = [];
        $this->resetValidation(['editBody', 'editUploads', 'editUploads.*']);
        $this->mentionResults = [];
        $this->allPicked = false;
    }

    public function toggleEditAttachmentRemoval(int $attachmentId): void
    {
        if ($this->editingId === null) {
            return;
        }

        $comment = $this->findComment($this->editingId);
        Gate::authorize('update', $comment);
        $comment->attachments()->findOrFail($attachmentId);

        if (in_array($attachmentId, $this->removedEditAttachmentIds, true)) {
            $this->removedEditAttachmentIds = array_values(array_diff($this->removedEditAttachmentIds, [$attachmentId]));
        } else {
            $this->removedEditAttachmentIds[] = $attachmentId;
        }

        $this->resetValidation(['editBody', 'editUploads']);
    }

    public function saveEdit(UpdateProgramComment $updater): void
    {
        if ($this->editingId === null) {
            return;
        }

        $comment = $this->findComment($this->editingId);
        Gate::authorize('update', $comment);

        [$body, $ids] = $this->encodeMentions($this->editBody);

        try {
            $updater->handle($comment, auth()->user(), $body, $ids, $this->editUploads, $this->removedEditAttachmentIds);
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $editField = $field === 'body' ? 'editBody' : preg_replace('/^uploads(?=\.|$)/', 'editUploads', $field);
                $errors[$editField] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }
        $this->cancelEdit();
        $this->mentionedUserIds = [];
    }

    public function deleteCommentAction(): Action
    {
        return $this->deletionAction(false);
    }

    public function deleteThreadAction(): Action
    {
        return $this->deletionAction(true);
    }

    private function deletionAction(bool $thread): Action
    {
        $name = $thread ? 'deleteThread' : 'deleteComment';
        $ability = $thread ? 'deleteThread' : 'delete';
        $label = fn (array $arguments): string => $thread ? 'Delete thread' : ($this->isReply($arguments) ? 'Delete reply' : 'Delete comment');

        return Action::make($name)
            ->color('danger')
            ->requiresConfirmation()
            ->modalIcon('heroicon-o-trash')
            ->modalHeading(fn (array $arguments): string => $label($arguments) . '?')
            ->modalDescription(function (array $arguments, MentionParser $parser) use ($thread, $ability) {
                $comment = $this->deletionTarget($arguments, $thread);
                Gate::authorize($ability, $comment);
                $excerpt = $comment->trashed() ? 'This comment was deleted.' : Str::squish(html_entity_decode(
                    strip_tags($parser->render($comment->body)->toHtml()),
                    ENT_QUOTES | ENT_HTML5,
                    'UTF-8',
                ));
                if ($excerpt === '') {
                    $excerpt = $comment->attachments()->orderBy('id')->value('original_name') ?? 'Attachment-only message';
                }
                $replies = $comment->isReply() ? 0 : $comment->replies()->where('program_id', $this->programId)->count();

                return new \Illuminate\Support\HtmlString(view('crs.livewire.partials.program-comment-delete-confirmation', [
                    'excerpt' => Str::limit($excerpt, 120),
                    'replies' => $replies,
                    'thread' => $thread,
                ])->render());
            })
            ->modalCancelAction(fn (Action $action): Action => $action->extraAttributes(['autofocus' => true]))
            ->modalSubmitActionLabel($label)
            ->action(function (array $arguments, DeleteProgramComment $deleter) use ($thread, $ability): void {
                $comment = $this->deletionTarget($arguments, $thread);
                Gate::authorize($ability, $comment);
                $editingTarget = $this->editingId === $comment->id
                    || ($thread && $this->editingId !== null && $comment->replies()->whereKey($this->editingId)->exists());
                $deleter->handle($comment, includeReplies: $thread);
                if ($this->replyingToId === $comment->id) {
                    $this->cancelReply();
                }
                if ($editingTarget) {
                    $this->cancelEdit();
                }
                $this->syncBaseline();
                $this->dispatch('program-comments-changed', programId: $this->programId);

                Notification::make()
                    ->title('Deleted')
                    ->success()
                    ->send();
            });
    }

    private function deletionTarget(array $arguments, bool $thread): ProgramComment
    {
        return ProgramComment::query()->withTrashed($thread)
            ->where('program_id', $this->programId)
            ->when($thread, fn ($query) => $query->whereNull('parent_id'))
            ->findOrFail((int) ($arguments['commentId'] ?? 0));
    }

    private function isReply(array $arguments): bool
    {
        return $this->findComment((int) ($arguments['commentId'] ?? 0))->parent_id !== null;
    }

    public function _finishUpload($name, $tmpPath, $isMultiple, $append = false)
    {
        if ($name === 'editUploads' && $this->editingId === null) {
            $this->dispatch('upload:errored', name: $name)->self();

            return;
        }

        if (in_array($name, ['uploads', 'replyUploads', 'editUploads'], true) && is_iterable($tmpPath)) {
            foreach ($tmpPath as $signedPath) {
                if (is_string($signedPath) && TemporaryUploadedFile::extractPathFromSignedPath($signedPath) === '') {
                    $this->dispatch('upload:errored', name: $name)->self();

                    throw ValidationException::withMessages([
                        $name => 'The server could not save this temporary attachment. Try a shorter filename or a smaller file.',
                    ]);
                }
            }
        }

        $this->finishLivewireUpload($name, $tmpPath, $isMultiple, $append || $name === 'editUploads');
    }

    public function discardCommentAttachment(int $index): void
    {
        unset($this->uploads[$index]);
        $this->uploads = array_values($this->uploads);
    }

    public function discardReplyAttachment(int $index): void
    {
        unset($this->replyUploads[$index]);
        $this->replyUploads = array_values($this->replyUploads);
    }

    public function discardEditAttachment(int $index): void
    {
        unset($this->editUploads[$index]);
        $this->editUploads = array_values($this->editUploads);
        $this->resetValidation(['editBody', 'editUploads', 'editUploads.*']);
    }

    private function snapshot(): array
    {
        $row = ProgramComment::query()
            ->where('program_id', $this->programId)
            ->selectRaw(
                'COALESCE(MAX(id), 0) as latest, COUNT(*) as total, COUNT(CASE WHEN id > ? AND user_id <> ? THEN 1 END) as unseen',
                [$this->seenLatestId, auth()->id()],
            )
            ->first();

        return [(int) $row->latest, (int) $row->total, (int) $row->unseen];
    }

    private function syncBaseline(?array $snapshot = null): void
    {
        [$this->seenLatestId, $this->seenCount] = $snapshot ?? $this->snapshot();
        $this->newCount = 0;
    }

    public function checkForNew(): void
    {
        [$latest, $total, $new] = $this->snapshot();
        $likesChanged = $this->seenLikeFingerprint !== $this->likeFingerprint();

        if ($latest === $this->seenLatestId && $total === $this->seenCount) {
            if (! $likesChanged) {
                $this->skipRender();
            }

            return;
        }

        // nothing newer, so something was deleted: refresh the feed now
        if ($latest <= $this->seenLatestId) {
            $this->syncBaseline([$latest, $total]);

            return;
        }

        // only my own posts (from another tab or device): show them straight away
        if ($new === 0) {
            $this->syncBaseline([$latest, $total]);

            return;
        }

        if ($new === $this->newCount) {
            if (! $likesChanged) {
                $this->skipRender();
            }

            return;
        }

        $this->newCount = $new;
    }

    private function likeFingerprint(): string
    {
        $counts = DB::table('program_comment_likes as likes')
            ->join('program_comments as comments', 'comments.id', '=', 'likes.comment_id')
            ->where('comments.program_id', $this->programId)
            ->where('comments.id', '<=', $this->seenLatestId)
            ->whereNull('comments.deleted_at')
            ->whereNotNull('likes.liked_at')
            ->groupBy('likes.comment_id')
            ->orderBy('likes.comment_id')
            ->selectRaw(
                'likes.comment_id, COUNT(*) as likes_count, MAX(CASE WHEN likes.user_id = ? THEN 1 ELSE 0 END) as viewer_liked',
                [auth()->id()],
            )
            ->get();

        return hash('sha256', $counts->toJson());
    }

    public function showNew(): void
    {
        $previousLatestId = $this->seenLatestId;
        $this->syncBaseline();
        $this->resetPage(self::COMMENTS_PAGE);

        $this->focusState = 'none';
        $this->focusParentId = null;
        $this->focusCommentId = ProgramComment::query()
            ->where('program_id', $this->programId)
            ->where('user_id', '!=', auth()->id())
            ->where('id', '>', $previousLatestId)
            ->where('id', '<=', $this->seenLatestId)
            ->orderByDesc('id')
            ->value('id');

        $this->resolveFocus();

        if ($this->focusCommentId !== null && $this->focusParentId !== null && $this->focusCommentId !== $this->focusParentId) {
            $this->dispatch('discussion-thread-focused', panelId: $this->getId(), parentId: $this->focusParentId);
        }

        app(ManageProgramDiscussionSubscription::class)->markRead($this->program(), auth()->user());
    }
    public function follow(ManageProgramDiscussionSubscription $subscriptions): void
    {
        $subscriptions->follow($this->program(), auth()->user(), markRead: true);
    }

    public function unfollow(ManageProgramDiscussionSubscription $subscriptions): void
    {
        $subscriptions->unfollow($this->program(), auth()->user());
    }

    public function mute(ManageProgramDiscussionSubscription $subscriptions): void
    {
        $subscriptions->mute($this->program(), auth()->user());
    }

    public function unmute(ManageProgramDiscussionSubscription $subscriptions): void
    {
        $subscriptions->unmute($this->program(), auth()->user());
    }

    public function setCommentLike(int $commentId, bool $liked, SetProgramCommentLike $reactions): void
    {
        $reactions->handle($this->findComment($commentId), auth()->user(), $liked);
    }

    public function loadCommentReplies(int $commentId): void
    {
        $comment = $this->feedQuery()->findOrFail($commentId);
        Gate::authorize('view', $comment);
        $this->rememberReplyThread($comment->id);
    }

    private function rememberReplyThread(int $commentId): void
    {
        if (! in_array($commentId, $this->loadedReplyThreads, true)) {
            $this->loadedReplyThreads[] = $commentId;
        }
    }

    public function openCommentLikes(int $commentId): void
    {
        $comment = $this->findComment($commentId);
        Gate::authorize('view', $comment);

        $this->resetPage('commentLikesPage');
        $this->commentLikesId = $comment->id;
    }

    public function closeCommentLikes(): void
    {
        $this->commentLikesId = null;
        $this->resetPage('commentLikesPage');
    }

    public function render(MentionParser $parser)
    {
        $this->seenLikeFingerprint = $this->likeFingerprint();
        $program = $this->program();
        $comments = $this->commentQuery();
        $subscription = $program->discussionSubscriptions()
            ->where('user_id', auth()->id())
            ->first();
        $likedComment = $this->commentLikesId === null ? null : $program->comments()->find($this->commentLikesId);
        $commentLikes = null;

        if ($likedComment) {
            Gate::authorize('view', $likedComment);
            $commentLikes = $likedComment->likes()
                ->with('user:id,name,avatar_path')
                ->orderByDesc('liked_at')
                ->orderByDesc('id')
                ->simplePaginate(12, pageName: 'commentLikesPage');
        }

        $userIds = $comments->getCollection()
            ->flatMap(function (ProgramComment $comment) use ($parser): array {
                return array_merge(
                    $parser->extractUserIds($comment->body),
                    ($comment->relationLoaded('replies') ? $comment->getRelation('replies') : collect())
                        ->flatMap(fn(ProgramComment $reply): array => $parser->extractUserIds($reply->body))
                        ->all()
                );
            })
            ->unique()
            ->values()
            ->all();

        $mentionUsers = $userIds === []
            ? collect()
            : \App\Crs\Models\User::query()->whereIn('id', $userIds)->get(['id', 'name'])->keyBy('id');

        return view('crs.livewire.program-discussion-panel', [
            'program' => $program,
            'comments' => $comments,
            'subscription' => $subscription,
            'parser' => $parser,
            'mentionUsers' => $mentionUsers,
            'likedComment' => $likedComment,
            'commentLikes' => $commentLikes,
            'commentCount' => $this->seenCount,
        ]);
    }

    private function program(): Project
    {
        return $this->resolvedProgram ??= Project::query()->findOrFail($this->programId);
    }

    private function findComment(int $commentId): ProgramComment
    {
        return ProgramComment::query()
            ->where('program_id', $this->programId)
            ->findOrFail($commentId);
    }

    private function commentQuery(): LengthAwarePaginator
    {
        $viewer = auth()->id();
        $viewerLike = fn ($query) => $query->where('user_id', $viewer);
        $perPage = max(1, (int) config('program-discussion.per_page'));

        $query = $this->feedQuery()
            ->withCount(['likes', 'replies as visible_replies_count' => fn ($query) => $query->where('id', '<=', $this->seenLatestId)])
            ->withExists(['likes as liked_by_viewer' => $viewerLike])
            ->with([
                'author',
                'attachments',
            ])
            ->when($this->loadedReplyThreads !== [], fn ($query) => $query->with([
                'replies' => fn ($replies) => $replies
                    ->whereIn('parent_id', $this->loadedReplyThreads)
                    ->where('id', '<=', $this->seenLatestId)
                    ->withCount('likes')
                    ->withExists(['likes as liked_by_viewer' => $viewerLike])
                    ->with(['author', 'attachments']),
            ]))
            ->latest()
            ->orderByDesc('id');

        $comments = $query->paginate($perPage, pageName: self::COMMENTS_PAGE);

        if ($comments->currentPage() > $comments->lastPage()) {
            $this->setPage($comments->lastPage(), self::COMMENTS_PAGE);

            return $query->paginate($perPage, pageName: self::COMMENTS_PAGE);
        }

        return $comments;
    }

    // private function refreshMentionResults(string $body): void
    // {
    //     if (!preg_match('/@([^\s@{]*)$/', $body, $matches)) {
    //         $this->mentionResults = [];

    //         return;
    //     }

    //     $this->mentionResults = app(MentionableUsers::class)
    //         ->search($this->program(), $matches[1])
    //         ->map(fn($user): array => [
    //             'id' => $user->id,
    //             'name' => $user->name,
    //             'email' => $user->email,
    //         ])
    //         ->all();
    // }

    public function searchMentions(string $query, string $target): void
    {
        if (!in_array($target, ['body', 'replyBody', 'editBody'], true)) {
            return;
        }

        $this->mentionTarget = $target;

        $users = app(MentionableUsers::class)
            ->search($this->program(), mb_substr($query, 0, 50))
            ->map(fn($user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ])
            ->all();

        if (mb_strtolower(trim($query)) === 'all' && $this->canMentionAll()) {
            array_unshift($users, [
                'id' => 0, // 0 = the @all row
                'name' => 'all',
                'email' => 'Notify everyone in this project',
            ]);
        }

        $this->mentionResults = $users;
    }

    public function clearMentions(): void
    {
        $this->mentionResults = [];
        $this->mentionTarget = '';
    }

    private function replaceMentionQuery(string $body, string $display): string
    {
        // "@" at the start or after whitespace, then up to two words (one space, no newline)
        $pattern = '/(^|\s)@[^\s@{]*(?: [^\s@{]*)?$/u';

        if (preg_match($pattern, $body)) {
            return (string) preg_replace_callback(
                $pattern,
                fn(array $m): string => $m[1] . $display,
                $body
            );
        }

        return rtrim($body) . ' ' . $display;
    }

    /**
     * "@Admin User" -> "@{user:2}". Returns the stored body and the ids actually still present in it.
     *
     * @return array{0: string, 1: list<int>}
     */
    private function encodeMentions(string $body): array
    {
        $ids = [];
        $map = $this->mentionMap;
        // longest names first, so "@Anna Lee" is not eaten by "@Anna"
        uasort($map, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        foreach ($map as $id => $name) {
            $pattern = '/@' . preg_quote($name, '/') . '(?![\p{L}\p{N}_])/u';
            $count = 0;
            $body = (string) preg_replace_callback($pattern, fn() => '@{user:' . $id . '}', $body, -1, $count);
            if ($count > 0) {
                $ids[] = (int) $id;
            }
        }

        if ($this->allPicked) {
            $body = (string) preg_replace('/@all(?![\p{L}\p{N}_])/iu', '@{all}', $body);
        }

        return [$body, array_values(array_unique($ids))];
    }

    /** "@{user:2}" -> "@Admin User" (for editing), and remember the names. */
    private function decodeMentions(string $body): string
    {
        if (str_contains($body, '@{all}')) {
            $this->allPicked = true;
            $body = str_replace('@{all}', '@all', $body);
        }

        return (string) preg_replace_callback('/@\{user:(\d+)\}/', function ($m) {
            $name = \App\Crs\Models\User::query()->whereKey((int) $m[1])->value('name');
            if ($name === null) {
                return $m[0];
            }
            $this->mentionMap[(int) $m[1]] = $name;

            return '@' . $name;
        }, $body);
    }

    private function resetComposer(): void
    {
        $this->body = '';
        $this->uploads = [];
        $this->mentionedUserIds = [];
        $this->mentionResults = [];
        $this->allPicked = false;
    }
}
