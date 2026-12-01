<?php

declare(strict_types=1);

namespace App\Domain\Lifecycle\Support;

use App\Domain\Contract\Models\Contract;
use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\TechnicalChange;
use App\Domain\Payment\Models\FinancialReconciliation;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectFollowUp;
use App\Domain\Project\Models\ProjectIssue;
use App\Domain\Report\Models\ProjectReport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The lifecycle's automatic updates: whenever something a step is judged
 * on is saved or removed, the well's lifecycle is brought up to date
 * once the change is committed. Nobody has to move a step by hand.
 */
final class LifecycleObserver
{
    /** The project fields a step reads; any other change leaves the lifecycle alone. */
    private const PROJECT_FIELDS = [
        'status', 'payment_status', 'archived_at', 'country_id', 'well_type_id', 'implementer_id',
        'project_owner_id', 'engineer_id', 'approved_budget', 'contracted_amount', 'donation_id', 'project_id', 'entry_source',
    ];

    /** Models that belong to one well through project_id. */
    private const PROJECT_CHILDREN = [
        ProjectEngineeringStage::class, Contract::class, ProjectPayment::class, FinancialReconciliation::class,
        ProjectIssue::class, TechnicalChange::class, ProjectReport::class, ProjectFollowUp::class,
        ProjectDocument::class, FieldFormRecord::class,
    ];

    public static function register(): void
    {
        Project::created(fn (Project $p) => self::queue($p->getKey()));
        Project::updated(function (Project $p): void {
            if ($p->wasChanged(self::PROJECT_FIELDS)) {
                self::queue($p->getKey());
            }
        });

        foreach (self::PROJECT_CHILDREN as $model) {
            $model::saved(fn (Model $m) => self::queue($m->getAttribute('project_id')));
            $model::deleted(fn (Model $m) => self::queue($m->getAttribute('project_id')));
        }

        // An email about a whole gift counts for each of its wells.
        DonorCommunication::saved(function (DonorCommunication $c): void {
            if ($c->project_id !== null) {
                self::queue($c->project_id);

                return;
            }

            Project::where('donation_id', $c->donation_id)->pluck('id')->each(fn ($id) => self::queue($id));
        });
    }

    private static function queue(mixed $projectId): void
    {
        if (! is_numeric($projectId)) {
            return;
        }

        DB::afterCommit(function () use ($projectId): void {
            $project = Project::find((int) $projectId);

            if ($project !== null) {
                app(LifecycleTracker::class)->sync($project);
            }
        });
    }
}
