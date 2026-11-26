<?php

namespace App\Crs\Services\ProgramDiscussion;

use App\Crs\Models\ProgramComment;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

class DeleteProgramComment
{
    public function handle(ProgramComment $comment): void
    {
        $id = $comment->id;

        DB::transaction(function () use ($comment, $id): void {
            $comment->delete();

            // the content is gone, so its notifications (read or not) would be dead ends
            DatabaseNotification::query()
                ->where('data->viewData->comment_id', $id)
                ->delete();
        });
    }
}
