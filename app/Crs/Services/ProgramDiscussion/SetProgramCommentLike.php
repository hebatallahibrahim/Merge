<?php

namespace App\Crs\Services\ProgramDiscussion;

use App\Crs\Models\ProgramComment;
use App\Crs\Models\ProgramCommentLike;
use App\Crs\Models\User;
use App\Crs\Support\ProgramDiscussionUrl;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class SetProgramCommentLike
{
    public function __construct(private MentionParser $mentions) {}

    public function handle(ProgramComment $comment, User $actor, bool $liked): void
    {
        DB::transaction(function () use ($comment, $actor, $liked): void {
            // Serialize likes on this message, including updates to its unread notification.
            $comment = ProgramComment::query()->lockForUpdate()->findOrFail($comment->getKey());
            Gate::forUser($actor)->authorize('view', $comment);

            $reaction = ProgramCommentLike::query()->where('comment_id', $comment->id)->where('user_id', $actor->id)->first();

            if ($reaction) {
                if ($liked !== ($reaction->liked_at !== null)) {
                    $reaction->update(['liked_at' => $liked ? now() : null]);

                    if (! $liked) {
                        $this->removeLikeFromNotifications($comment, $actor);
                    }
                }

                return;
            }

            if (! $liked) {
                return;
            }

            ProgramCommentLike::create(['comment_id' => $comment->id, 'user_id' => $actor->id, 'liked_at' => now()]);
            $this->notifyAuthor($comment, $actor);
        });
    }

    private function notifyAuthor(ProgramComment $comment, User $actor): void
    {
        $author = $comment->author;
        if (! $author || $author->is($actor) || ! $author->can('view', $comment)) {
            return;
        }

        if ($comment->program->discussionSubscriptions()->where('user_id', $author->id)->whereNotNull('muted_at')->exists()) {
            return;
        }

        $pending = $this->likeNotifications($author, $comment)
            ->whereNull('read_at')
            ->whereNotNull('data->viewData->actor_ids')
            ->first();
        $actorIds = [(string) $actor->id, ...($pending?->data['viewData']['actor_ids'] ?? [])];
        $notification = $this->buildNotification($comment, $actorIds);

        if ($pending) {
            $pending->forceFill(['data' => $notification->getDatabaseMessage(), 'created_at' => now()])->save();

            return;
        }

        $notification->sendToDatabase($author);
    }

    private function removeLikeFromNotifications(ProgramComment $comment, User $actor): void
    {
        $author = $comment->author;
        if (! $author || $author->is($actor)) {
            return;
        }

        $actorId = (string) $actor->id;
        $alerts = $this->likeNotifications($author, $comment)
            ->whereJsonContains('data->viewData->actor_ids', $actorId)
            ->get();

        foreach ($alerts as $alert) {
            $remaining = array_values(array_diff($alert->data['viewData']['actor_ids'], [$actorId]));

            if ($remaining === []) {
                $alert->delete();
            } else {
                $alert->update(['data' => $this->buildNotification($comment, $remaining)->getDatabaseMessage()]);
            }
        }

        // Older alerts have only a name. Remove a single-like alert only when this message
        // has no other recorded liker, so a shared display name cannot remove another alert.
        if ($alerts->isEmpty() && ! ProgramCommentLike::query()
            ->where('comment_id', $comment->id)->where('user_id', '!=', $actor->id)->exists()) {
            $this->likeNotifications($author, $comment)
                ->whereNull('data->viewData->actor_ids')
                ->where('data->viewData->count', 1)
                ->where('data->viewData->latest_actor', $actor->name)
                ->delete();
        }
    }

    private function likeNotifications(User $author, ProgramComment $comment): MorphMany
    {
        return $author->notifications()
            ->where('data->viewData->kind', 'program_comment_like')
            ->where('data->viewData->comment_id', (string) $comment->id);
    }

    /** @param non-empty-list<string> $actorIds */
    private function buildNotification(ProgramComment $comment, array $actorIds): Notification
    {
        $names = User::query()->whereKey(array_slice($actorIds, 0, 2))->pluck('name', 'id');
        $others = count($actorIds) - 1;
        $actorName = e(Str::limit($names->get($actorIds[0], 'Someone'), 26, '…'));
        $likers = match ($others) {
            0 => $actorName,
            1 => $actorName . ' and ' . e(Str::limit($names->get($actorIds[1], 'someone else'), 26, '…')),
            default => "{$actorName} and {$others} others",
        };
        $messageType = $comment->isReply() ? 'reply' : 'comment';

        return Notification::make()
            ->title("{$likers} liked your {$messageType}")
            ->body($this->notificationContext($comment))
            ->icon('heroicon-o-hand-thumb-up')
            ->viewData([
                'kind' => 'program_comment_like',
                'comment_id' => (string) $comment->id,
                'count' => $others + 1,
                'actor_ids' => $actorIds,
            ])
            ->actions([
                Action::make('open')
                    ->label($comment->isReply() ? 'View reply' : 'View comment')
                    ->url(ProgramDiscussionUrl::forComment($comment))
                    ->markAsRead(),
            ]);
    }

    private function notificationContext(ProgramComment $comment): string
    {
        $program = $comment->program;
        $code = trim((string) $program->project_code);
        $title = Str::limit(Str::squish($program->title ?? ''), 64, '…');
        $heading = implode(' · ', array_filter([$code, $title], fn (string $value): bool => $value !== ''));

        $message = html_entity_decode(strip_tags($this->mentions->render($comment->body)->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $excerpt = Str::limit(Str::squish($message), 90, '…');

        return ($heading === '' ? '' : e($heading) . '<br>')
            . ($excerpt === '' ? 'Attachment-only message' : '“' . e($excerpt) . '”');
    }
}
