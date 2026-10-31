<?php

declare(strict_types=1);

namespace App\Domain\Project\Support;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use App\Domain\Project\States\Construction;
use App\Domain\Project\States\Contracted;
use App\Domain\Project\States\CountryAssigned;
use App\Domain\Project\States\DonationReceived;
use App\Domain\Project\States\Drilling;
use App\Domain\Project\States\ImplementerAssigned;
use App\Domain\Project\States\Inauguration;
use App\Domain\Project\States\ProjectState;
use Throwable;

/**
 * What a project needs next, in the words of the person who has to do it.
 *
 * The team kept moving between the Projects list (stage buttons) and the
 * project page (engineering) without knowing what was holding a well up.
 * This reads the same rules the stage actions enforce, so the checklist
 * never says "ready" while the button says "not possible yet".
 */
final readonly class NextStep
{
    /** The milestones shown in the tracker, in order. */
    public const MILESTONES = [
        'Gift received',
        'Country',
        'Contract',
        'Drilling',
        'Construction',
        'Inauguration',
        'Closed',
    ];

    /**
     * @param  array<int, array{label: string, done: bool, detail: ?string}>  $checks
     * @param  string|null  $action  The stage action that takes the step (ProjectsTable::stageActions()).
     */
    public function __construct(
        public string $title,
        public string $explanation,
        public array $checks = [],
        public ?string $action = null,
        public ?string $actionLabel = null,
        public bool $finished = false,
    ) {}

    public function isReady(): bool
    {
        return collect($this->checks)->every(fn (array $check): bool => $check['done']);
    }

    /**
     * Whether the button would only be refused. "Record funds received"
     * is the fix for an open check, so it stays usable; a stage move with
     * a check still open is greyed out instead of answering with an error.
     */
    public function isBlocked(): bool
    {
        return ! $this->isReady() && $this->action !== 'recordFunding';
    }

    public function openChecks(): int
    {
        return collect($this->checks)->reject(fn (array $check): bool => $check['done'])->count();
    }

    /**
     * Index into MILESTONES of the stage the project is at.
     *
     * A cancelled project answers with the stage it had reached when it
     * was cancelled, read from its history, so the tracker does not tick
     * off milestones it never got to.
     */
    public static function milestone(Project $project): int
    {
        $status = $project->status;

        if ($status instanceof Cancelled) {
            $from = $project->statusHistory()->where('to_status', Cancelled::getMorphClass())->value('from_status');

            if ($from === null) {
                return 0;
            }

            try {
                $status = ProjectState::make($from, $project);
            } catch (Throwable) {
                return 0;
            }
        }

        return match (true) {
            $status instanceof DonationReceived => 0,
            $status instanceof CountryAssigned,
            $status instanceof ImplementerAssigned => 1,
            $status instanceof Contracted => 2,
            $status instanceof Drilling => 3,
            $status instanceof Construction => 4,
            $status instanceof Inauguration => 5,
            $status instanceof Cancelled => 0,
            default => 6,
        };
    }

    public static function for(Project $project): self
    {
        $status = $project->status;

        return match (true) {
            $status instanceof DonationReceived => new self(
                'Choose the location',
                'The gift is in. Decide where this well will be built: country, province or city, village, and the GPS point if known.',
                action: 'assignCountry',
                actionLabel: 'Choose location',
            ),

            $status instanceof CountryAssigned, $status instanceof ImplementerAssigned => new self(
                'Choose the partner and sign the contract',
                "One step picks a partner working in {$project->country?->name} and signs the contract. The price comes from the partner's agreed rate, or is typed in where there is none.",
                action: 'signContract',
                actionLabel: 'Contract partner',
            ),

            $status instanceof Contracted => self::beforeDrilling($project),

            $status instanceof Drilling => self::gated(
                $project,
                'Move to construction',
                'Construction waits for the engineer to review the drilling.',
                EngineeringStage::gatesBeforeDrilling() + 1,
                EngineeringStage::gatesBeforeConstruction(),
                'toConstruction',
                'Move to construction',
                // Mirrors AdvanceProjectStage: a well brought in from earlier
                // records never had its review kept here, and the button
                // moves it on regardless.
                exempt: $project->isHistorical(),
            ),

            $status instanceof Construction => new self(
                'Move to inauguration',
                'When the pump, tank and works are finished and the well is ready to hand over.',
                action: 'toInauguration',
                actionLabel: 'Move to inauguration',
            ),

            $status instanceof Inauguration => self::beforeClosing($project),

            $status instanceof Closed => new self(
                'Closed',
                'This well is finished'.($project->closed_at ? ' since '.$project->closed_at->format('d M Y') : '').'.',
                finished: true,
            ),

            $status instanceof Cancelled => new self(
                'Cancelled',
                'This project was cancelled'.($project->cancellation_reason ? ': '.$project->cancellation_reason : '.'),
                finished: true,
            ),

            default => new self($status->label(), ''),
        };
    }

    private static function beforeDrilling(Project $project): self
    {
        $threshold = PaymentStatus::threshold();
        $contracted = (float) $project->contracted_amount;
        $received = (float) $project->amount_received;
        $share = $contracted > 0 ? (int) floor($received / $contracted * 100) : 0;
        $needed = max(0, $contracted * $threshold - $received);

        $funding = [
            'label' => 'At least '.round($threshold * 100).'% of the contract funded',
            'done' => $project->isFinanciallyReady(),
            'detail' => '$'.number_format($received, 2).' of $'.number_format($contracted, 2)." received ({$share}%)"
                .($needed > 0 ? ', $'.number_format($needed, 2).' more needed. Use "Record funds received".' : '.'),
        ];

        $step = self::gated(
            $project,
            'Start drilling',
            'Drilling starts once the money is in and the engineer has signed the feasibility and permits approvals.',
            1,
            EngineeringStage::gatesBeforeDrilling(),
            'startExecution',
            'Start drilling',
            [$funding],
        );

        // Money is the one thing the stage buttons can fix from here.
        return $step->isReady() || $funding['done']
            ? $step
            : new self($step->title, $step->explanation, $step->checks, 'recordFunding', 'Record funds received');
    }

    private static function beforeClosing(Project $project): self
    {
        $checks = $project->engineeringStages()
            ->where('is_recorded_outcome', true)
            ->get()
            ->reject(fn (ProjectEngineeringStage $s): bool => $s->requirement === 'not_applicable')
            ->map(fn (ProjectEngineeringStage $s): array => [
                'label' => $s->stage->label().' recorded',
                'done' => ! $s->blocksClosure(),
                'detail' => $s->blocksClosure() ? 'Engineering tab: "Mark as done" on stage '.$s->sequence.'.' : null,
            ])
            ->values()
            ->all();

        return new self(
            'Close the project',
            'Technical acceptance and handover happen on site; the system only needs them noted before the well is closed.',
            $checks,
            'close',
            'Close project',
        );
    }

    /**
     * A step held by engineering approval gates between two sequences.
     *
     * @param  array<int, array{label: string, done: bool, detail: ?string}>  $extra
     */
    private static function gated(
        Project $project,
        string $title,
        string $explanation,
        int $from,
        int $to,
        string $action,
        string $actionLabel,
        array $extra = [],
        bool $exempt = false,
    ): self {
        $gates = $project->engineeringStages()
            ->where('is_approval_gate', true)
            ->whereBetween('sequence', [$from, $to])
            ->get()
            ->map(function (ProjectEngineeringStage $gate) use ($exempt): array {
                $missing = $gate->missingDeliverables();

                return [
                    'label' => 'Approval: '.$gate->stage->label(),
                    'done' => $exempt || $gate->isSettled(),
                    'detail' => match (true) {
                        $gate->isSettled() => null,
                        $exempt => 'Not needed: this well was brought in from earlier records.',
                        $missing !== [] => 'Engineering tab, stage '.$gate->sequence.': still needs '.implode('; ', $missing).'. Use "Add deliverable".',
                        default => 'Engineering tab, stage '.$gate->sequence.': ready for "Approve".',
                    },
                ];
            })
            ->all();

        return new self($title, $explanation, [...$extra, ...$gates], $action, $actionLabel);
    }
}
