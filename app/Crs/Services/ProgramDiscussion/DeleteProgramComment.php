<?php

namespace App\Crs\Services\ProgramDiscussion;

use App\Crs\Models\ProgramComment;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

class DeleteProgramComment
{
    public function handle(ProgramComment $comment, bool $includeReplies = false): void
    {
        DB::transaction(function () use ($comment, $includeReplies): void {
            $comment = ProgramComment::withTrashed()->lockForUpdate()->findOrFail($comment->id);
            $ids = [$comment->id];
            if ($includeReplies) {
                $replies = $comment->replies()->where('program_id', $comment->program_id);
                $ids = array_merge($ids, (clone $replies)->pluck('id')->all());
                $replies->reorder()->delete();
            }

            if (! $comment->trashed()) {
                $comment->delete();
            }

            // the content is gone, so its notifications (read or not) would be dead ends
            DatabaseNotification::query()
                ->whereIn('data->viewData->comment_id', $ids)
                ->delete();
        });
    }
}
