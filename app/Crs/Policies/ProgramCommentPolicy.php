<?php

namespace App\Crs\Policies;

use App\Crs\Models\CommentAttachment;
use App\Crs\Models\ProgramComment;
use App\Crs\Models\Project;
use App\Crs\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProgramCommentPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user, Project $project): bool
    {
        return $user->can('view', $project);
    }

    public function view(User $user, ProgramComment $programComment): bool
    {
        $programComment->loadMissing('program');

        return $programComment->program !== null
            && $user->can('view', $programComment->program);
    }

    public function create(User $user, Project $project): bool
    {
        return $user->can('view', $project);
    }

    public function update(User $user, ProgramComment $programComment): bool
    {
        if ($programComment->trashed()) {
            return false;
        }

        return $this->view($user, $programComment)
            && (int) $programComment->user_id === (int) $user->id;
    }

    public function delete(User $user, ProgramComment $programComment): bool
    {
        if ($programComment->trashed()) {
            return false;
        }

        if (! $this->view($user, $programComment)) {
            return false;
        }

        return (int) $programComment->user_id === (int) $user->id
            || $this->moderate($user);
    }

    public function download(User $user, CommentAttachment $attachment): bool
    {
        $attachment->loadMissing('comment.program');

        if ($attachment->comment === null) {
            return false;
        }

        return $this->view($user, $attachment->comment);
    }

    public function deleteThread(User $user, ProgramComment $comment): bool
    {
        return $comment->parent_id === null
            && $user->can(ProgramComment::DELETE_THREAD_PERMISSION)
            && $this->view($user, $comment);
    }

    public function mention(User $user, Project $project, User $target): bool
    {
        return $user->can('view', $project) && $target->can('view', $project);
    }

    public function moderate(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }
}
