<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Actions;

use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Engineering\Models\WellTypeStage;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use App\Notifications\TeamNotifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Sets, for one project, whether a stage is required or optional and
 * which of its items are required. The client wants this changed on the
 * well itself; the template stays as it is for every other project.
 *
 * Only an item that differs from its template keeps a row, so a later
 * change to the template still reaches the items left as they were.
 */
final readonly class SetStageRequirements
{
    public function __construct(private TeamNotifier $notifier) {}

    /**
     * @param  array<int|string, bool>  $items  definition id => required
     */
    public function handle(ProjectEngineeringStage $stage, string $requirement, array $items): void
    {
        $project = $stage->project;

        if ($project->status instanceof Closed || $project->status instanceof Cancelled) {
            throw InvalidProjectTransition::projectFinished();
        }

        if ($stage->isSettled()) {
            throw InvalidProjectTransition::stageSettled($stage->stage->label());
        }

        $requirement = $requirement === WellTypeStage::OPTIONAL ? WellTypeStage::OPTIONAL : WellTypeStage::REQUIRED;

        // The template's word on each item this stage asks for, read from
        // the list itself rather than the copies this project has changed.
        $defaults = StageDeliverableDefinition::whereIn('id', $stage->applicableDefinitions()->modelKeys())
            ->pluck('is_required', 'id')
            ->map(fn ($required): bool => (bool) $required);

        DB::transaction(function () use ($stage, $requirement, $items, $defaults) {
            $stage->forceFill(['requirement' => $requirement])->save();

            foreach ($items as $id => $required) {
                $id = (int) $id;

                if (! $defaults->has($id)) {
                    continue;
                }

                if ((bool) $required === $defaults[$id]) {
                    $stage->itemOverrides()->where('definition_id', $id)->delete();

                    continue;
                }

                $stage->itemOverrides()->updateOrCreate(
                    ['definition_id' => $id],
                    ['is_required' => (bool) $required, 'changed_by' => Auth::id()],
                );
            }
        });

        $stage->refresh();

        // Making things optional can leave a started gate with nothing owed.
        if ($stage->is_approval_gate && $stage->status === ProjectEngineeringStage::IN_PROGRESS
            && $stage->missingDeliverables() === []) {
            $this->notifier->readyForApproval($stage);
        }
    }
}
