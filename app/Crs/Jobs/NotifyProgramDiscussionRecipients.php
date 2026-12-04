<?php

namespace App\Crs\Jobs;

use App\Crs\Models\ProgramComment;
use App\Crs\Models\ProgramDiscussionSubscription;
use App\Crs\Models\User;
use App\Crs\Support\ProgramDiscussionUrl;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class NotifyProgramDiscussionRecipients implements ShouldQueue
{
    use Queueable;

    // public bool $afterCommit = true;
    public function __construct(public int $commentId)
    {
        $this->afterCommit = true;
    }

    public function handle(): void
    {
        $comment = ProgramComment::query()
            ->with([
                'author',
                'program',
                'mentions',
                'parent.author',
                'parent.replies',
            ])
            ->find($this->commentId);

        if ($comment === null || $comment->program === null || $comment->author === null) {
            return;
        }

        $actorId = (int) $comment->user_id;
        $mentionIds = $comment->mentions->pluck('mentioned_user_id')->map(fn(mixed $id): int => (int) $id);
        $mutedIds = ProgramDiscussionSubscription::query()
            ->where('program_id', $comment->program_id)
            ->whereNotNull('muted_at')
            ->pluck('user_id')
            ->map(fn(mixed $id): int => (int) $id);

        $recipientIds = collect();

        foreach ($mentionIds as $userId) {
            if ($mutedIds->contains($userId)) {
                continue;
            }

            $recipientIds->put($userId, 'mention');
        }
        if ($comment->mentions_all) {
            app(\App\Crs\Services\ProgramDiscussion\MentionableUsers::class)
                ->query($comment->program)
                ->pluck('id')
                ->map(fn(mixed $id): int => (int) $id)
                ->each(function (int $userId) use ($actorId, $mutedIds, $recipientIds): void {
                    if ($userId === $actorId || $mutedIds->contains($userId) || $recipientIds->has($userId)) {
                        return;
                    }
                    $recipientIds->put($userId, 'all');
                });
        }
        if ($comment->isReply()) {
            $participantIds = collect([$comment->parent?->user_id])
                ->merge($comment->parent?->replies->pluck('user_id') ?? [])
                ->map(fn(mixed $id): int => (int) $id)
                ->filter(fn(int $id): bool => $id > 0 && $id !== $actorId);

            foreach ($participantIds as $userId) {
                if ($mutedIds->contains($userId) || $recipientIds->has($userId)) {
                    continue;
                }
                $recipientIds->put($userId, 'reply');
            }
        } else {
            $followerIds = ProgramDiscussionSubscription::query()
                ->where('program_id', $comment->program_id)
                ->whereNotNull('followed_at')   // <-- new
                ->whereNull('muted_at')
                ->where('user_id', '!=', $actorId)
                ->pluck('user_id')
                ->map(fn(mixed $id): int => (int) $id);

            foreach ($followerIds as $userId) {
                if ($recipientIds->has($userId)) {
                    continue;
                }
                $recipientIds->put($userId, 'follow');
            }
        }

        $recipientIds->forget($actorId);

        $users = User::query()
            ->whereIn('id', $recipientIds->keys())
            ->get()
            ->filter(fn(User $user): bool => $user->can('view', $comment->program));

        $url = ProgramDiscussionUrl::forComment($comment);
        $programTitle = $comment->program->title ?: 'Project';
        $actorName = $comment->author->name;

        foreach ($users as $user) {
            $reason = $recipientIds->get($user->id);
            [$title, $body] = match ($reason) {
                'all' => [
                    $actorName . ' notified everyone',
                    'Message for everyone in ' . $programTitle . '.',
                ],
                'mention' => [
                    $actorName . ' mentioned you',
                    'You were mentioned in a discussion on ' . $programTitle . '.',
                ],
                'reply' => [
                    $actorName . ' replied to a discussion',
                    'There is a new reply in ' . $programTitle . '.',
                ],
                default => [
                    $actorName . ' commented on a project you follow',
                    'New comment on ' . $programTitle . '.',
                ],
            };

            Notification::make()
                ->title($title)
                ->body($body)
                ->icon('heroicon-o-chat-bubble-left-right')
                ->viewData(['comment_id' => $comment->id])   // new
                ->actions([
                    Action::make('open')
                        ->label('View comment')
                        ->url($url)
                        ->markAsRead(),
                ])
                ->sendToDatabase($user);
        }
    }
}
