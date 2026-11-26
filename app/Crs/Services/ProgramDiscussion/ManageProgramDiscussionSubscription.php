<?php

namespace App\Crs\Services\ProgramDiscussion;

use App\Crs\Models\ProgramDiscussionSubscription;
use App\Crs\Models\Project;
use App\Crs\Models\User;
use Symfony\Component\Clock\now;

class ManageProgramDiscussionSubscription
{
    private function row(Project $program, User $user): ProgramDiscussionSubscription
    {
        return ProgramDiscussionSubscription::query()->firstOrNew([
            'program_id' => $program->id,
            'user_id' => $user->id,
        ]);
    }

    /** Follow = get all new comments. Clears any mute. */
    public function follow(Project $program, User $user, bool $markRead = false): ProgramDiscussionSubscription
    {
        $subscription = $this->row($program, $user);

        $subscription->followed_at ??= now();
        $subscription->muted_at = null;

        if ($markRead) {
            $subscription->last_read_at = now();
        }

        $subscription->save();

        return $subscription;
    }

    /** Back to default: mentions and replies only. Keeps the row for read tracking. */
    public function unfollow(Project $program, User $user): void
    {
        ProgramDiscussionSubscription::query()
            ->where('program_id', $program->id)
            ->where('user_id', $user->id)
            ->update(['followed_at' => null]);
    }

    /** Mute = nothing at all, not even mentions. Also stops following. */
    public function mute(Project $program, User $user): ProgramDiscussionSubscription
    {
        $subscription = $this->row($program, $user);

        $subscription->muted_at = now();
        $subscription->followed_at = null;
        $subscription->save();

        return $subscription;
    }

    /** Unmute returns to the default state, not to following. */
    public function unmute(Project $program, User $user): ProgramDiscussionSubscription
    {
        $subscription = $this->row($program, $user);

        $subscription->muted_at = null;
        $subscription->save();

        return $subscription;
    }

    /** Read tracking only. It never changes follow or mute state. */
    public function markRead(Project $program, User $user): ProgramDiscussionSubscription
    {
        $subscription = $this->row($program, $user);

        $subscription->last_read_at = now();
        $subscription->save();

        return $subscription;
    }

    public function unreadCount(Project $program, User $user): int
    {
        $subscription = ProgramDiscussionSubscription::query()
            ->where('program_id', $program->id)
            ->where('user_id', $user->id)
            ->first();

        $query = $program->comments()->where('user_id', '!=', $user->id);

        if ($subscription?->last_read_at) {
            $query->where('created_at', '>', $subscription->last_read_at);
        }

        return $query->count();
    }
}