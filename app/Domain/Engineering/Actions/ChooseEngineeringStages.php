<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Actions;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\WellTypeStage;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Sets which engineering stages a project goes through: from a template,
 * with stages ticked on or off by hand where this well differs.
 *
 * Only untouched stages change. A stage that has started, has evidence
 * handed in, or was signed off keeps what it has; rewriting it would
 * hide work already done. Those are returned so the screen can say so.
 */
final readonly class ChooseEngineeringStages
{
    /**
     * @param  array<int, string>  $stages  Stage values that apply; the rest become not applicable.
     * @param  array<int, string>|null  $optional  Of those, the ones that are optional. Null takes the template's word.
     * @return array<int, string> Labels of the stages left as they were because work had begun.
     */
    public function handle(Project $project, ?EngineeringTemplate $template, array $stages, ?array $optional = null): array
    {
        if ($project->status instanceof Closed || $project->status instanceof Cancelled) {
            throw InvalidProjectTransition::projectFinished();
        }

        $kept = [];

        DB::transaction(function () use ($project, $template, $stages, $optional, &$kept) {
            $project->forceFill(['engineering_template_id' => $template?->getKey()])->save();

            foreach ($project->engineeringStages()->withCount('submissions')->get() as $row) {
                /** @var ProjectEngineeringStage $row */
                $applies = in_array($row->stage->value, $stages, true);

                // As the team marked it; failing that, required unless the
                // template says optional (a stage the template leaves out
                // but the team ticks is required).
                $isOptional = $optional !== null
                    ? in_array($row->stage->value, $optional, true)
                    : $template?->requirementFor($row->stage) === WellTypeStage::OPTIONAL;

                $requirement = ! $applies
                    ? WellTypeStage::NOT_APPLICABLE
                    : ($isOptional ? WellTypeStage::OPTIONAL : WellTypeStage::REQUIRED);

                // A stage with work keeps everything, including the template
                // its checklist came from: what it asks for must not change
                // under evidence already handed in.
                if (self::hasWork($row)) {
                    if ($requirement !== $row->requirement) {
                        $kept[] = "{$row->sequence}. {$row->stage->label()}";
                    }

                    continue;
                }

                // Taking a gate out waives it, so only someone who may sign
                // that gate may (as with "Not applicable").
                if ($requirement !== $row->requirement && $row->is_approval_gate
                    && ! app(ApproveEngineeringStage::class)->mayApprove($row, Auth::user())) {
                    $kept[] = "{$row->sequence}. {$row->stage->label()}";

                    continue;
                }

                $row->forceFill([
                    'engineering_template_id' => $template?->getKey(),
                    'requirement' => $requirement,
                    'status' => $applies ? ProjectEngineeringStage::PENDING : ProjectEngineeringStage::NOT_APPLICABLE,
                    'note' => $applies ? null : 'Not part of this well\'s stages'.($template ? " ({$template->name})." : '.'),
                    'completed_at' => null,
                ])->save();
            }
        });

        return $kept;
    }

    /**
     * Started, evidence handed in, or decided: anything beyond a fresh
     * stage. A stage waived by hand ("Not applicable", with a reason) is a
     * decision and carries a completion date; one left out by a template
     * does not.
     */
    public static function hasWork(ProjectEngineeringStage $stage): bool
    {
        $fresh = ($stage->status === ProjectEngineeringStage::PENDING
                || ($stage->status === ProjectEngineeringStage::NOT_APPLICABLE && $stage->completed_at === null))
            && $stage->approved_at === null;

        $submissions = $stage->submissions_count ?? $stage->submissions()->count();

        return ! $fresh || $submissions > 0;
    }

    /**
     * The stages a template applies, for ticking the boxes.
     *
     * @return array<int, string>
     */
    public static function stagesIn(EngineeringTemplate $template): array
    {
        return collect(EngineeringStage::cases())
            ->filter(fn (EngineeringStage $s): bool => $template->requirementFor($s) !== WellTypeStage::NOT_APPLICABLE)
            ->map(fn (EngineeringStage $s): string => $s->value)
            ->values()
            ->all();
    }
}
