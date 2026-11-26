<?php

namespace App\Crs\Services\ProgramDiscussion;

use App\Crs\Models\ProgramComment;
use App\Crs\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class UpdateProgramComment
{
    public function __construct(
        private MentionParser $mentions,
        private MentionableUsers $mentionableUsers,
        private StoreCommentAttachments $attachments,
    ) {
    }

    /**
     * @param  list<int>  $mentionedUserIds
     * @param  list<UploadedFile>  $uploads
     * @param  list<int>  $removedAttachmentIds
     */
    public function handle(
        ProgramComment $comment,
        User $actor,
        string $body,
        array $mentionedUserIds = [],
        array $uploads = [],
        array $removedAttachmentIds = [],
    ): ProgramComment {
        $body = $this->mentions->tokenize($body, $mentionedUserIds);
        $stored = [];
        $committed = false;

        try {
            $comment = DB::transaction(function () use ($comment, $body, $mentionedUserIds, $uploads, $removedAttachmentIds, &$stored, &$committed): ProgramComment {
                $comment = ProgramComment::query()->lockForUpdate()->findOrFail($comment->getKey());
                $removed = $comment->attachments()->whereKey($removedAttachmentIds)->lockForUpdate()->get();
                $retainedCount = $comment->attachments()->count() - $removed->count();

                $this->updateBodyAndMentions($comment, $body, $mentionedUserIds, $retainedCount + count($uploads));

                foreach ($removed as $attachment) {
                    $attachment->delete();
                }

                DB::afterCommit(function () use ($removed, &$committed): void {
                    $committed = true;
                    foreach ($removed as $attachment) {
                        $this->attachments->deleteFile($attachment->disk, $attachment->path);
                    }
                });

                $stored = $this->attachments->handle($comment, $uploads, $retainedCount);

                return $comment;
            });
        } catch (Throwable $exception) {
            if (! $committed) {
                foreach ($stored as $attachment) {
                    $this->attachments->deleteFile($attachment->disk, $attachment->path);
                }
            }

            throw $exception;
        }

        return $comment->fresh(['author', 'mentions', 'attachments']) ?? $comment;
    }

    private function updateBodyAndMentions(ProgramComment $comment, string $body, array $mentionedUserIds, int $attachmentCount): void
    {
        // an edit may keep an existing @all, but can never add one
        $hasAll = str_contains($body, '@{all}');

        if ($hasAll && !$comment->mentions_all) {
            $body = str_replace('@{all}', '@all', $body);
            $hasAll = false;
        }

        $maxLength = (int) config('program-discussion.max_body_length');

        if (trim($body) === '' && $attachmentCount === 0) {
            throw ValidationException::withMessages([
                'body' => 'Write a comment or attach a file.',
            ]);
        }

        if (mb_strlen($body) > $maxLength) {
            throw ValidationException::withMessages([
                'body' => 'Comments may be at most ' . $maxLength . ' characters.',
            ]);
        }

        $comment->body = $body;
        $comment->mentions_all = $hasAll;
        $comment->edited_at = now();
        $comment->save();

        $ids = collect($this->mentions->extractUserIds($body))
            ->merge($mentionedUserIds)
            ->map(fn(mixed $id): int => (int) $id)
            ->filter(fn(int $id): bool => $id > 0)
            ->unique()
            ->values();

        $comment->loadMissing('program');
        $users = User::query()->whereIn('id', $ids)->get()->keyBy('id');
        $validIds = $ids
            ->filter(function (int $id) use ($users, $comment): bool {
                $user = $users->get($id);

                return $user !== null
                    && $comment->program !== null
                    && $this->mentionableUsers->canBeMentioned($user, $comment->program);
            })
            ->values()
            ->all();

        $comment->mentions()->delete();
        foreach ($validIds as $userId) {
            $comment->mentions()->create([
                'mentioned_user_id' => $userId,
            ]);
        }
    }
}
