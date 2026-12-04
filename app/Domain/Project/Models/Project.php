<?php

declare(strict_types=1);

namespace App\Domain\Project\Models;

use App\Crs\Models\Project as CrsProgramme;
use App\Domain\Contract\Models\Contract;
use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Donation\Models\Donation;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\TechnicalChange;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Lifecycle\Models\ProjectLifecycleEvent;
use App\Domain\Lifecycle\Models\ProjectLifecycleStep;
use App\Domain\Payment\Models\FinancialReconciliation;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Payment\Support\ReconciliationStatus;
use App\Domain\Project\States\ProjectState;
use App\Domain\Report\Models\ProjectReport;
use App\Models\User;
use App\Platform\Wells\CrsLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\ModelStates\HasStates;

/**
 * One water project, from funding through to closure.
 *
 * A project holds three independent positions: an operational stage, a
 * funding status, and an engineering position. Keeping them apart lets a
 * project be under construction, seventy per cent funded and awaiting
 * technical approval at the same moment.
 *
 * Data and relationships only. Operations live in Domain\Project\Actions.
 */
class Project extends Model
{
    use HasStates;

    protected $guarded = [];

    /**
     * Fields whose every change is written to project_field_changes: the
     * well's identity, place, partner and money. Its stage has its own
     * history (ProjectTransitioner).
     */
    public const AUDITED_FIELDS = [
        'project_id', 'well_type_id', 'country_id', 'region_id', 'district', 'village',
        'latitude', 'longitude', 'implementer_id', 'contracted_amount', 'approved_budget',
        'crs_project_id',
    ];

    protected static function booted(): void
    {
        // A well brought over from the CRS is linked to the programme its code
        // names as it is saved (see CrsLink for why only those). Only when the
        // code changes and no link is set, so a link chosen (or cleared) by
        // hand stays as it is.
        static::saving(function (self $project) {
            if ($project->crs_project_id === null
                && $project->entry_source === CrsLink::LINKED_BY_CODE
                && $project->isDirty('project_id')) {
                $project->crs_project_id = CrsLink::programmeIdFor($project->project_id);
            }
        });

        static::updated(function (self $project) {
            foreach (self::AUDITED_FIELDS as $field) {
                if (! $project->wasChanged($field)) {
                    continue;
                }

                DB::table('project_field_changes')->insert([
                    'project_id' => $project->getKey(),
                    'field' => $field,
                    'old_value' => self::scalar($project->getRawOriginal($field)),
                    'new_value' => self::scalar($project->getAttributes()[$field] ?? null),
                    'changed_by' => Auth::id(),
                    'changed_at' => now(),
                ]);
            }
        });

        // A deleted well leaves no row behind, so the log keeps who removed
        // which well and when (audit R-05).
        static::deleted(fn (self $project) => Log::warning('Project deleted', [
            'id' => $project->getKey(),
            'project_id' => $project->project_id,
            'status' => $project->getRawOriginal('status'),
            'donation_id' => $project->donation_id,
            'user_id' => Auth::id(),
        ]));
    }

    private static function scalar(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    protected function casts(): array
    {
        return [
            'status' => ProjectState::class,
            'payment_status' => PaymentStatus::class,
            'contracted_amount' => 'decimal:2',
            'amount_received' => 'decimal:2',
            'actual_depth' => 'decimal:2',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'completed_at' => 'date',
            'closed_at' => 'date',
            'archived_at' => 'datetime',
            'next_action_due' => 'date',
            'approved_budget' => 'decimal:2',
            'closed_on_time' => 'boolean',
            'admin_fee' => 'decimal:2',
            'admin_fee_rate' => 'decimal:2',
            'budget_approved_at' => 'datetime',
            'stage_target_date' => 'date',
            'country_assigned_at' => 'datetime',
            'implementer_assigned_at' => 'datetime',
            'lifecycle_since' => 'datetime',
        ];
    }

    /** The well's lifecycle steps (Main Phase → Sub-Phase → Step), kept by LifecycleTracker. */
    public function lifecycleSteps(): HasMany
    {
        return $this->hasMany(ProjectLifecycleStep::class)->orderBy('sequence');
    }

    /** Every change of a lifecycle step's status or of the well's position, newest first. */
    public function lifecycleEvents(): HasMany
    {
        return $this->hasMany(ProjectLifecycleEvent::class)->latest('occurred_at')->latest('id');
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class);
    }

    public function wellType(): BelongsTo
    {
        return $this->belongsTo(WellType::class);
    }

    /** The CRS programme this well was funded under (merge day 4). */
    public function crsProgramme(): BelongsTo
    {
        return $this->belongsTo(CrsProgramme::class, 'crs_project_id');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** The template its engineering stages were set from, if any. */
    public function engineeringTemplate(): BelongsTo
    {
        return $this->belongsTo(EngineeringTemplate::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function implementer(): BelongsTo
    {
        return $this->belongsTo(Implementer::class);
    }

    public function contract(): HasOne
    {
        return $this->hasOne(Contract::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ProjectPayment::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ProjectReport::class);
    }

    public function engineeringStages(): HasMany
    {
        return $this->hasMany(ProjectEngineeringStage::class)->orderBy('sequence');
    }

    /** Emails asking the donor to choose the location, newest first. */
    public function locationRequests(): HasMany
    {
        return $this->hasMany(LocationRequest::class)->latest('id');
    }

    public function technicalChanges(): HasMany
    {
        return $this->hasMany(TechnicalChange::class);
    }

    /** The engineering field forms (E01 to E18) filled in for this well. */
    public function fieldFormRecords(): HasMany
    {
        return $this->hasMany(FieldFormRecord::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ProjectDocument::class);
    }

    /** Finance's reconciliations of this well, newest first. */
    public function reconciliations(): HasMany
    {
        return $this->hasMany(FinancialReconciliation::class)->latest('id');
    }

    /** Where the final reconciliation stands: its newest row, or not started. */
    public function reconciliationStatus(): ReconciliationStatus
    {
        return $this->reconciliations()->first(['id', 'status'])?->status ?? ReconciliationStatus::Pending;
    }

    /** Reconciled and closed: approved by a second person in Finance. */
    public function isReconciled(): bool
    {
        return $this->reconciliations()->closed()->exists();
    }

    public function budgetApprovedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'budget_approved_by');
    }

    /** Post-handover visits, soonest first. */
    public function followUps(): HasMany
    {
        return $this->hasMany(ProjectFollowUp::class)->orderBy('due_date');
    }

    /** The well's issues and blockers register. */
    public function issues(): HasMany
    {
        return $this->hasMany(ProjectIssue::class);
    }

    /** Every time the well was archived or reopened, newest first. */
    public function archiveEvents(): HasMany
    {
        return $this->hasMany(ProjectArchiveEvent::class)->latest('id');
    }

    /** The named Project Owner the client's workbook asks for on every active well. */
    public function projectOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'project_owner_id');
    }

    public function engineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'engineer_id');
    }

    public function nextActionOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'next_action_owner_id');
    }

    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    /**
     * Archived: the record is kept and routine editing has stopped. Kept
     * apart from the stage, so an archived well still counts as closed.
     */
    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ProjectStatusHistory::class)->latest('changed_at');
    }

    public function reallocatedTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reallocated_to_project_id');
    }

    /** Predates the system: entered by hand, with no gift behind it. */
    /**
     * Loads in the same query what WorkStatus and ProjectTimeline would
     * otherwise ask for one well at a time: whether a blocker holds it,
     * whether a stage or a field form waits for a check, and when it
     * entered its current stage. Used by the lists, the KPIs and the
     * alerts, which deal with hundreds of wells at once.
     */
    public function scopeWithWorkFacts(Builder $query): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select($query->getModel()->getTable().'.*');
        }

        return $query
            ->withExists(['issues as facts_on_hold' => fn ($q) => $q->holding()])
            ->withExists(['engineeringStages as facts_stage_submitted' => fn ($q) => $q->where('status', ProjectEngineeringStage::SUBMITTED)])
            ->withExists(['fieldFormRecords as facts_form_submitted' => fn ($q) => $q->where('status', FieldFormRecord::SUBMITTED)])
            ->addSelect(['facts_stage_entered_at' => ProjectStatusHistory::query()
                ->selectRaw('max(changed_at)')
                ->whereColumn('project_status_histories.project_id', 'projects.id')
                ->whereColumn('project_status_histories.to_status', 'projects.status')]);
    }

    /** A fact loaded by withWorkFacts(), or null when it was not loaded. */
    public function workFact(string $name): mixed
    {
        return array_key_exists($name, $this->attributes) ? $this->attributes[$name] : null;
    }

    public function hasWorkFacts(): bool
    {
        return array_key_exists('facts_on_hold', $this->attributes);
    }

    public function isHistorical(): bool
    {
        return in_array($this->entry_source, ['manual', 'imported'], true);
    }

    public function donorName(): ?string
    {
        return $this->donation?->donor_name ?? $this->historical_donor_name;
    }

    public function hasLocation(): bool
    {
        return $this->country_id !== null;
    }

    public function isFinanciallyReady(): bool
    {
        return $this->payment_status->allowsExecution();
    }

    /**
     * Whether every approval gate up to and including the given sequence
     * has been signed off.
     */
    public function isTechnicallyApproved(?int $upToSequence = null): bool
    {
        return $this->outstandingGates($upToSequence) === [];
    }

    /**
     * Labels of the approval gates not yet signed off, up to and
     * including the given sequence.
     *
     * @return array<int, string>
     */
    public function outstandingGates(?int $upToSequence = null): array
    {
        return $this->engineeringStages()
            ->where('is_approval_gate', true)
            ->when($upToSequence !== null, fn ($q) => $q->where('sequence', '<=', $upToSequence))
            ->whereNotIn('status', [
                ProjectEngineeringStage::APPROVED,
                ProjectEngineeringStage::NOT_APPLICABLE,
            ])
            ->orderBy('sequence')
            ->get()
            ->map(fn (ProjectEngineeringStage $stage): string => $stage->stage->label())
            ->all();
    }

    /**
     * Technically approved is ready for execution. Funding used to count
     * too, until the client dropped the 70% rule (5 November 2026).
     *
     * Only the gates that come before drilling count here. The
     * post-drilling review judges a well that exists, so it gates
     * construction instead (see AdvanceProjectStage).
     */
    public function isReadyForExecution(): bool
    {
        return $this->isTechnicallyApproved(EngineeringStage::gatesBeforeDrilling());
    }
}
