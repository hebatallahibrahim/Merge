<?php

declare(strict_types=1);

namespace App\Domain\Project\Support;

use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use App\Domain\Project\States\Inauguration;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where a well's work stands, kept apart from its stage (the client's
 * workbook of 19 November 2026, "Standardize Phase vs Status": one shared
 * status list across every phase).
 *
 * It is worked out, never typed: each value follows from something
 * already on the record, so it cannot drift from the facts. In order of
 * precedence, the first that applies wins.
 */
enum WorkStatus: string
{
    case Archived = 'archived';
    case Cancelled = 'cancelled';
    case Closed = 'closed';
    case OnHold = 'on_hold';
    case PendingApproval = 'pending_approval';
    case Completed = 'completed';
    case PendingAction = 'pending_action';
    case InProgress = 'in_progress';

    public static function of(Project $project): self
    {
        return match (true) {
            $project->isArchived() => self::Archived,
            $project->status instanceof Cancelled => self::Cancelled,
            $project->status instanceof Closed => self::Closed,
            // A blocker on the issues register.
            ($project->hasWorkFacts() ? (bool) $project->workFact('facts_on_hold') : IssueRegister::holdsProject($project)) => self::OnHold,
            self::awaitsApproval($project) => self::PendingApproval,
            // Built and inaugurated; closing is what remains.
            $project->status instanceof Inauguration => self::Completed,
            // A next action named, with who does it.
            filled($project->next_action) && $project->next_action_owner_id !== null => self::PendingAction,
            default => self::InProgress,
        };
    }

    /**
     * Narrows a project query to the wells that of() puts under this
     * status, so the list can be filtered by a value that is never stored.
     * Each status is its own rule plus "none of the ones before it", which
     * keeps the order of precedence of of().
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public static function constrain(Builder $query, self $status): Builder
    {
        foreach (self::rules() as $case => $rule) {
            if ($case === $status->value) {
                return $rule === null ? $query : $query->where($rule);
            }

            $query->whereNot($rule);
        }

        return $query;
    }

    /**
     * The SQL side of of(), in the same order. In Progress has no rule of
     * its own: it is whatever is left.
     *
     * @return array<string, (Closure(Builder<Project>): void)|null>
     */
    private static function rules(): array
    {
        return [
            self::Archived->value => fn (Builder $q) => $q->whereNotNull('projects.archived_at'),
            self::Cancelled->value => fn (Builder $q) => $q->where('projects.status', Cancelled::$name),
            self::Closed->value => fn (Builder $q) => $q->where('projects.status', Closed::$name),
            self::OnHold->value => fn (Builder $q) => $q->whereHas('issues', fn (Builder $i) => $i->holding()),
            self::PendingApproval->value => fn (Builder $q) => $q
                ->whereHas('engineeringStages', fn (Builder $s) => $s->where('status', ProjectEngineeringStage::SUBMITTED))
                ->orWhereHas('fieldFormRecords', fn (Builder $f) => $f->where('status', FieldFormRecord::SUBMITTED)),
            self::Completed->value => fn (Builder $q) => $q->where('projects.status', Inauguration::$name),
            self::PendingAction->value => fn (Builder $q) => $q
                ->whereNotNull('projects.next_action')
                ->where('projects.next_action', '!=', '')
                ->whereNotNull('projects.next_action_owner_id'),
            self::InProgress->value => null,
        ];
    }

    public function label(): string
    {
        return match ($this) {
            self::Archived => 'Archived',
            self::Cancelled => 'Cancelled',
            self::Closed => 'Closed',
            self::OnHold => 'On Hold',
            self::PendingApproval => 'Pending Approval',
            self::Completed => 'Completed',
            self::PendingAction => 'Pending Action',
            self::InProgress => 'In Progress',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::OnHold => 'danger',
            self::PendingApproval => 'info',
            self::PendingAction => 'warning',
            self::Completed, self::Closed => 'success',
            default => 'gray',
        };
    }

    /**
     * Something handed in and waiting for a signature: a stage sent for
     * review, or a field form waiting for its check.
     */
    private static function awaitsApproval(Project $project): bool
    {
        if ($project->hasWorkFacts()) {
            return (bool) $project->workFact('facts_stage_submitted') || (bool) $project->workFact('facts_form_submitted');
        }

        return $project->engineeringStages()->where('status', ProjectEngineeringStage::SUBMITTED)->exists()
            || $project->fieldFormRecords()->where('status', FieldFormRecord::SUBMITTED)->exists();
    }
}
