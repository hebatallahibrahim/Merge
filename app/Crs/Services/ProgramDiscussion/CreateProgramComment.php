<?php

namespace App\Crs\Services\ProgramDiscussion;

use App\Crs\Jobs\NotifyProgramDiscussionRecipients;
use App\Crs\Models\ProgramComment;
use App\Crs\Models\Project;
use App\Crs\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateProgramComment
{
    public function __construct(
        private MentionParser $mentions,
        private MentionableUsers $mentionableUsers,
        private StoreCommentAttachments $attachments,
        private ManageProgramDiscussionSubscription $subscriptions,
    ) {
    }

    /**
     * @param  list<int>  $mentionedUserIds
     * @param  list<UploadedFile>  $uploads
     */
    public function handle(
        Project $program,
        User $author,
        string $body,
        ?int $parentId = null,
        array $mentionedUserIds = [],
        array $uploads = [],
    ): ProgramComment {
        $body = $this->mentions->tokenize($body, $mentionedUserIds);
        $mentionsAll = str_contains($body, '@{all}');

        if ($mentionsAll && !$author->can('Mention:All')) {
            $body = str_replace('@{all}', '@all', $body);
            $mentionsAll = false;
        }
        $this->validate($body, $uploads);

        $mentionIds = $this->validatedMentionIds($program, $body, $mentionedUserIds);

        $comment = DB::transaction(function () use ($program, $author, $body, $parentId, $mentionIds, $uploads, $mentionsAll): ProgramComment {
            $parent = $this->resolveParent($program, $parentId);
            $comment = ProgramComment::query()->create([
                'program_id' => $program->id,
                'user_id' => $author->id,
                'parent_id' => $parent?->id,
                'body' => $body,
                'mentions_all' => $mentionsAll,
            ]);

            $this->syncMentions($comment, $mentionIds);
            $this->attachments->handle($comment, $uploads);
            $this->subscriptions->follow($program, $author);

            return $comment->fresh(['author', 'mentions', 'attachments', 'parent']) ?? $comment;
        });

        DB::afterCommit(function () use ($comment): void {
            NotifyProgramDiscussionRecipients::dispatch($comment->id);
        });

        return $comment;
    }

    /**
     * @param  list<UploadedFile>  $uploads
     */
    private function validate(string $body, array $uploads): void
    {
        $maxLength = (int) config('program-discussion.max_body_length');

        if ($body === '' && $uploads === []) {
            throw ValidationException::withMessages([
                'body' => 'Write a comment or attach a file.',
            ]);
        }

        if (mb_strlen($body) > $maxLength) {
            throw ValidationException::withMessages([
                'body' => 'Comments may be at most ' . $maxLength . ' characters.',
            ]);
        }
    }

    private function resolveParent(Project $program, ?int $parentId): ?ProgramComment
    {
        if ($parentId === null) {
            return null;
        }

        $parent = ProgramComment::query()
            ->withTrashed()
            ->where('program_id', $program->id)
            ->whereKey($parentId)
            ->lockForUpdate()
            ->first();

        if ($parent === null) {
            throw ValidationException::withMessages([
                'parent_id' => 'The comment you are replying to was not found.',
            ]);
        }

        if ($parent->trashed()) {
            throw ValidationException::withMessages([
                'parent_id' => 'This comment was deleted before your reply could be posted.',
            ]);
        }

        if ($parent->parent_id !== null) {
            throw ValidationException::withMessages([
                'parent_id' => 'Replies can only be added to top-level comments.',
            ]);
        }

        return $parent;
    }

    /**
     * @param  list<int>  $mentionedUserIds
     * @return list<int>
     */
    private function validatedMentionIds(Project $program, string $body, array $mentionedUserIds): array
    {
        $ids = collect($this->mentions->extractUserIds($body))
            ->merge($mentionedUserIds)
            ->map(fn(mixed $id): int => (int) $id)
            ->filter(fn(int $id): bool => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $users = User::query()->whereIn('id', $ids)->get()->keyBy('id');

        return $ids
            ->filter(function (int $id) use ($users, $program): bool {
                $user = $users->get($id);

                return $user !== null && $this->mentionableUsers->canBeMentioned($user, $program);
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $mentionIds
     */
    private function syncMentions(ProgramComment $comment, array $mentionIds): void
    {
        $comment->mentions()->delete();

        foreach ($mentionIds as $userId) {
            $comment->mentions()->create([
                'mentioned_user_id' => $userId,
            ]);
        }
    }
}
