<?php

declare(strict_types=1);

namespace App\Domain\Lifecycle\Support;

use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Donation\Support\DonorEmailTemplates;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\TechnicalChange;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectFollowUp;
use App\Domain\Project\Models\ProjectIssue;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use App\Domain\Project\States\Construction;
use App\Domain\Project\States\Contracted;
use App\Domain\Project\States\CountryAssigned;
use App\Domain\Project\States\Drilling;
use App\Domain\Project\States\ImplementerAssigned;
use App\Domain\Project\States\Inauguration;
use App\Domain\Report\Models\ProjectReport;
use Illuminate\Support\Collection;

/**
 * What is true of one well, read once, for the lifecycle steps to be
 * judged against (WaterWellSteps). Every fact is something the system
 * already records; nothing here is typed in for the lifecycle's sake.
 */
final class ProjectFacts
{
    /** @var array<string, string> engineering stage value => its status on this well */
    public array $stages = [];

    /** @var array<string, bool> engineering stage value => it has a document filed against it */
    public array $stageDocuments = [];

    public bool $contract = false;

    public bool $contractAccepted = false;

    public float $paidOut = 0.0;

    public bool $anyPayment = false;

    public bool $reconciled = false;

    /** Finance has started the final reconciliation, or submitted it for approval. */
    public bool $reconciliationOpen = false;

    /** @var list<string> template keys of emails sent about this well */
    public array $emailsSent = [];

    /** @var list<string> types of reports sent to the donor */
    public array $reportsSent = [];

    public bool $reportDue = false;

    public bool $formSubmitted = false;

    public bool $formDraft = false;

    public ?ProjectIssue $hold = null;

    public ?TechnicalChange $openChange = null;

    /** @var Collection<int, ProjectFollowUp> */
    public Collection $followUps;

    /** The order of the well's stage in its life: 0 Donation Received … 7 Closed. */
    public int $stageOrder = 0;

    public function __construct(public readonly Project $project)
    {
        $this->followUps = collect();
    }

    public static function of(Project $project): self
    {
        $f = new self($project);

        $f->stageOrder = self::stageOrder($project);

        $stages = $project->engineeringStages()->get(['id', 'stage', 'status']);
        foreach ($stages as $stage) {
            $f->stages[$stage->stage->value] = $stage->status;
        }

        $documented = $project->documents()->whereNotNull('engineering_stage_id')->pluck('engineering_stage_id')->unique();
        foreach ($stages as $stage) {
            if ($documented->contains($stage->id)) {
                $f->stageDocuments[$stage->stage->value] = true;
            }
        }

        $contract = $project->contract()->first(['id', 'accepted_at']);
        $f->contract = $contract !== null;
        $f->contractAccepted = $contract?->accepted_at !== null;

        $payments = $project->payments()->get(['direction', 'amount']);
        $f->anyPayment = $payments->isNotEmpty();
        $f->paidOut = (float) $payments->where('direction', ProjectPayment::DIRECTION_OUT)->sum('amount');

        $f->reconciled = $project->isReconciled();
        $f->reconciliationOpen = $project->reconciliationStatus()->isOpen();

        $f->emailsSent = DonorCommunication::query()
            ->where('status', DonorCommunication::STATUS_SENT)
            ->where('kind', DonorCommunication::KIND_EMAIL_SENT)
            ->where(fn ($q) => $q->where('project_id', $project->getKey())
                // An email about the whole gift speaks for each of its wells.
                ->orWhere(fn ($q) => $q->whereNull('project_id')->where('donation_id', $project->donation_id ?? 0)))
            ->whereNotNull('template')
            ->pluck('template')->unique()->values()->all();

        $reports = $project->reports()->get(['type', 'status']);
        $f->reportsSent = $reports->where('status', ProjectReport::SENT)->pluck('type')->unique()->values()->all();
        $f->reportDue = $reports->where('status', ProjectReport::DUE)->isNotEmpty();

        $forms = $project->fieldFormRecords()->pluck('status');
        $f->formSubmitted = $forms->contains(FieldFormRecord::SUBMITTED) || $forms->contains(FieldFormRecord::CHECKED);
        $f->formDraft = $forms->isNotEmpty();

        $f->hold = $project->issues()->holding()->latest('id')->first();
        $f->openChange = $project->technicalChanges()->where('status', TechnicalChange::PENDING)->latest('id')->first();
        $f->followUps = $project->followUps()->get();

        return $f;
    }

    /** Stage names in the order of a well's life, for a cancelled well's last stage. */
    private const STAGE_ORDER = [
        'donation_received' => 0, 'country_assigned' => 1, 'implementer_assigned' => 2, 'contracted' => 3,
        'drilling' => 4, 'construction' => 5, 'inauguration' => 6, 'closed' => 7,
    ];

    /**
     * 0 Donation Received, 1 Location Assigned, 2 Partner Assigned, 3 Contracted, 4 Drilling, 5 Construction, 6 Inauguration, 7 Closed.
     *
     * A cancelled well keeps the order of the stage it was cancelled from, so
     * cancelling does not undo the steps it had completed (audit R-07).
     */
    public static function stageOrder(Project $project): int
    {
        if ($project->status instanceof Cancelled) {
            $from = $project->statusHistory()->where('to_status', Cancelled::getMorphClass())->latest('id')->value('from_status');

            return self::STAGE_ORDER[$from] ?? 0;
        }

        return match (true) {
            $project->status instanceof Closed => 7,
            $project->status instanceof Inauguration => 6,
            $project->status instanceof Construction => 5,
            $project->status instanceof Drilling => 4,
            $project->status instanceof Contracted => 3,
            $project->status instanceof ImplementerAssigned => 2,
            $project->status instanceof CountryAssigned => 1,
            default => 0,
        };
    }

    /** The status of one engineering stage on this well, or null when the well does not carry it. */
    public function stage(EngineeringStage $stage): ?string
    {
        return $this->stages[$stage->value] ?? null;
    }

    public function stageStarted(EngineeringStage $stage): bool
    {
        return in_array($this->stage($stage), [ProjectEngineeringStage::IN_PROGRESS, ProjectEngineeringStage::SUBMITTED, ProjectEngineeringStage::APPROVED, ProjectEngineeringStage::REJECTED], true);
    }

    public function emailed(string $template): bool
    {
        return in_array($template, $this->emailsSent, true);
    }

    public function completionEmailed(): bool
    {
        return $this->emailed(DonorEmailTemplates::COMPLETION_UPDATE);
    }

    public function locationEmailed(): bool
    {
        return $this->emailed(DonorEmailTemplates::LOCATION_UPDATE);
    }
}
