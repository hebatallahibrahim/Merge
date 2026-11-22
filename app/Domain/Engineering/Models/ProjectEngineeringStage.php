<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Models;

use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class ProjectEngineeringStage extends Model
{
    public const PENDING = 'pending';

    public const IN_PROGRESS = 'in_progress';

    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const NOT_APPLICABLE = 'not_applicable';

    protected $guarded = [];

    /** @var Collection<int, StageDeliverableDefinition>|null */
    private ?Collection $definitionsCache = null;

    protected function casts(): array
    {
        return [
            'stage' => EngineeringStage::class,
            'is_approval_gate' => 'boolean',
            'is_recorded_outcome' => 'boolean',
            'started_at' => 'date',
            'completed_at' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(StageDeliverableSubmission::class, 'project_engineering_stage_id');
    }

    public function isSettled(): bool
    {
        return in_array($this->status, [self::APPROVED, self::NOT_APPLICABLE], true);
    }

    public function isRequired(): bool
    {
        return $this->requirement === WellTypeStage::REQUIRED;
    }

    public function isOptional(): bool
    {
        return $this->requirement === WellTypeStage::OPTIONAL;
    }

    /**
     * Whether this stage stops the project closing.
     *
     * Only the recorded outcomes do, and only because someone might
     * simply have forgotten to note them. It is a reminder, not a
     * verdict on whether the work was done properly.
     */
    public function blocksClosure(): bool
    {
        return $this->is_recorded_outcome
            && $this->requirement !== WellTypeStage::NOT_APPLICABLE
            && ! $this->isSettled();
    }

    /**
     * Whether every required deliverable has been handed in.
     *
     * An optional stage carries no obligation, so nothing is checked.
     * Requirements are also filtered to the project type: a shallow well
     * is not asked for a pumping test it never had to do.
     */
    public function deliverablesComplete(): bool
    {
        return $this->missingDeliverables() === [];
    }

    /**
     * What is still owed, worded for the person who has to supply it.
     *
     * A submission counts until someone rejects it. Approving the stage
     * is the review: the engineer looks at what was handed in and signs
     * off, and that sign-off accepts it (ApproveEngineeringStage).
     *
     * @return array<int, string> e.g. "Drilling photographs (2 of 6)"
     */
    public function missingDeliverables(): array
    {
        if ($this->isOptional()) {
            return [];
        }

        $missing = [];
        $counts = $this->countableSubmissions();

        foreach ($this->requiredDefinitions() as $definition) {
            $have = $counts[$definition->getKey()] ?? 0;

            if ($have < $definition->minimum_count) {
                $missing[] = "{$definition->name} ({$have} of {$definition->minimum_count})";
            }
        }

        return $missing;
    }

    /** "4 / 6" across every required item, or null when nothing is owed. */
    public function deliverableProgress(): ?string
    {
        $definitions = $this->requiredDefinitions();

        if ($this->isOptional() || $definitions->isEmpty()) {
            return null;
        }

        $counts = $this->countableSubmissions();
        $need = $definitions->sum('minimum_count');
        $have = $definitions->sum(fn (StageDeliverableDefinition $d): int => min($counts[$d->getKey()] ?? 0, $d->minimum_count));

        return "{$have} / {$need}";
    }

    /**
     * Everything the stage asks for and how much is in, for showing on
     * the Engineering tab under the stage itself.
     *
     * @return array<int, array{name: string, type: string, required: bool, have: int, need: int}>
     */
    public function checklist(): array
    {
        $counts = $this->countableSubmissions();

        return $this->applicableDefinitions()
            ->map(fn (StageDeliverableDefinition $d): array => [
                'name' => $d->name,
                'type' => $d->typeLabel(),
                // An optional stage owes nothing, whatever the item says.
                'required' => $d->is_required && ! $this->isOptional(),
                'have' => $counts[$d->getKey()] ?? 0,
                'need' => $d->minimum_count,
            ])
            ->values()
            ->all();
    }

    /**
     * Held for the life of this instance: the Engineering tab asks for
     * them several times per row, and they do not change mid-request.
     *
     * @return Collection<int, StageDeliverableDefinition>
     */
    public function applicableDefinitions(): Collection
    {
        if ($this->definitionsCache !== null) {
            return $this->definitionsCache;
        }

        $definitions = $this->templateDefinitions()
            ?? StageDeliverableDefinition::where('stage', $this->stage->value)
                ->whereNull('engineering_template_stage_id')
                ->where(fn ($q) => $q->whereNull('well_type_id')
                    ->orWhere('well_type_id', $this->project?->well_type_id))
                ->orderBy('id')
                ->get();

        // This well's own say on what is required (SetStageRequirements).
        // Applied to the loaded copies only; the shared list is never saved.
        $overrides = $this->exists
            ? $this->itemOverrides()->pluck('is_required', 'definition_id')
            : collect();

        foreach ($definitions as $definition) {
            if ($overrides->has($definition->getKey())) {
                $definition->is_required = (bool) $overrides[$definition->getKey()];
                $definition->syncOriginalAttribute('is_required');
            }
        }

        return $this->definitionsCache = $definitions;
    }

    /** Items made required or optional on this project only. */
    public function itemOverrides(): HasMany
    {
        return $this->hasMany(StageItemOverride::class, 'project_engineering_stage_id');
    }

    /**
     * This stage's template's own list. Where it has one, it replaces the
     * general list: a small well's template can ask for one photograph
     * where the general list asks for six. Read from the stage, not the
     * project, so a stage already under way keeps the list it started
     * with if the project later switches template.
     *
     * @return Collection<int, StageDeliverableDefinition>|null
     */
    private function templateDefinitions(): ?Collection
    {
        $templateId = $this->engineering_template_id;

        if ($templateId === null) {
            return null;
        }

        $own = StageDeliverableDefinition::where('stage', $this->stage->value)
            ->whereHas('templateStage', fn ($q) => $q->where('engineering_template_id', $templateId))
            ->orderBy('id')
            ->get();

        return $own->isEmpty() ? null : $own;
    }

    public function refresh()
    {
        $this->definitionsCache = null;

        return parent::refresh();
    }

    /** @return Collection<int, StageDeliverableDefinition> */
    private function requiredDefinitions(): Collection
    {
        return $this->applicableDefinitions()->where('is_required', true)->values();
    }

    /**
     * Handed in and not turned down, per deliverable, in one query.
     *
     * @return array<int, int> definition id => count
     */
    private function countableSubmissions(): array
    {
        return $this->submissions()
            ->where(fn ($q) => $q->where('is_accepted', true)->orWhereNull('reviewed_at'))
            ->selectRaw('definition_id, count(*) as aggregate')
            ->groupBy('definition_id')
            ->pluck('aggregate', 'definition_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }
}
