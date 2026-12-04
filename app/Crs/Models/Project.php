<?php

namespace App\Crs\Models;

use App\Crs\Actions\Projects\GenerateNextProjectSerialNo;
use App\Crs\Enums\ProjectStatus;
use App\Crs\Enums\ProjectSubPhase;
use App\Crs\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Project extends Model
{
    // 'projects' is the wells table; CRS programmes live in crs_projects.
    protected $table = 'crs_projects';

    // use BelongsToTenant;
    use HasFactory;
    use LogsActivity;
    use SoftDeletes, Prunable;

    public const DELETED_RETENTION_MONTHS = 6;

    protected $fillable = [
        'serial_no',
        'project_code',
        'sub_code',
        'title',
        'start_date',
        'end_date',

        'region',
        'country',
        'state',
        'city',
        'city_new',

        'office',
        'partner_id',

        'proposal',
        'mou_fa',
        'report',
        'objection',
        'objection_reason',
        'status',
        'sub_phase',
        'status_note',

        'donate_type',
        'category_id',
        'sub_category_id',
        'child_category_id',
        'donation_category_id',
        'donation_sub_category_id',
        'donation_child_category_id',
        'sustainability',

        'project_type',
        'donation_for',
        'donner_name',
        'donor_cost',
        'award_amount',

        'documents_link',
        'media_link',
        'air_link',
        'valuation_link',
        'bill_of_lading',
        'delivery_confirmation',
        'tracking_link',
        'program_report_link',
        'program_duration',
        'program_for',
        'completed_sections',
        'total_sections',

        'container_order_num',
        'shelter',
        'liters',
        'wells',
        'families_households',
        'individuals',
        'total_beneficiaries',
        'meals',
        'meat_protein',
        'masjid',
        'orphans',
        'agreement_amount',
        'completion_amount',
        'cost_per_unit',

        'destination',
        'valuation',
        'handling',
        'shipping',
        'tracking_number',
        'distribution_cost',
        'boys',
        'girls',
        'elderly_male',
        'elderly_female',
        'adult_male',
        'adult_female',
        'mothers_and_newborns',
        'displaced_male',
        'displaced_female',
        'animals',
        'shelter_disabled',
        'water_truck',
        'water_bottles',
        'calories',
        'food_parcel',

        'consultations',
        'surgeries',
        'trainees',

        'total_children',
        'total_elderly',
        'total_adults',
        'total_displaced',

        'description',
        'donation_description',
        'inkind_description',
        'why_pendding',
        'differentiation_reason',
        'notes',
        'expected_individuals',
        'expected_households',

        'interim_report',
        'interim_report_due_date',
        'completion_report_due_date',
    ];

    protected $casts = [
        'total_children' => 'integer',
        'total_elderly' => 'integer',
        'total_adults' => 'integer',
        'total_displaced' => 'integer',
        'city_new' => 'array',

        'objection' => 'boolean',

        'valuation' => 'decimal:2',
        'distribution_cost' => 'decimal:2',
        'donor_cost' => 'decimal:2',
        'award_amount' => 'decimal:2',
        'calories' => 'decimal:2',
        'food_parcel' => 'integer',

        'meals' => 'integer',
        // 'donation_child_category_id' => 'array',
        'status' => ProjectStatus::class,
        'sub_phase' => ProjectSubPhase::class,
    ];



    public function prunable(): Builder
    {
        return static::onlyTrashed()
            ->where('deleted_at', '<=', now()->subMonths(self::DELETED_RETENTION_MONTHS));
    }

    protected static function booted(): void
    {
        static::saving(function (self $project): void {
            if ($project->isDirty(['status', 'sub_phase'])
                && $project->sub_phase !== null
                && $project->sub_phase->phase() !== $project->status) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'sub_phase' => 'Choose a sub-phase that belongs to the selected phase.',
                ]);
            }
        });



        static::saved(function (Project $project) {
            self::clearBadgeCache();
            cache()->forget('total_projects_count');
            cache()->forget('project_code_years');
        });

        // Clear badge cache whenever a project is deleted
        static::deleted(function (Project $project) {
            self::clearBadgeCache();
            cache()->forget('total_projects_count');
            cache()->forget('project_code_years');
        });

        static::restored(function (Project $project) {
            cache()->forget('total_projects_count');
            cache()->forget('project_code_years');
        });

        static::creating(function (Project $project) {
            if (blank($project->serial_no)) {
                $project->serial_no = app(GenerateNextProjectSerialNo::class)->handle();
                $project->serialAutoAssigned = true;
            }
        });

        // Project-level totals used by reports (removed in v3, restored: BUG-008).
        static::saving(function (Project $model) {
            // Only when a breakdown exists: a project that holds just a total keeps it.
            foreach ([
                'total_children' => ['boys', 'girls'],
                'total_elderly' => ['elderly_male', 'elderly_female'],
                'total_adults' => ['adult_male', 'adult_female'],
                'total_displaced' => ['displaced_male', 'displaced_female'],
            ] as $total => [$male, $female]) {
                $sum = (int) ($model->{$male} ?? 0) + (int) ($model->{$female} ?? 0);
                if ($sum > 0) {
                    $model->{$total} = $sum;
                }
            }
        });

        // Program code P-KE-EDU-2026-00001: generated once office and sector are known,
        // then kept as is (only users with Edit:ProjectCode may change it).
        static::saving(function (Project $project) {
            // New project: give it its serial first, so the code takes the same year.
            if (!$project->exists && blank($project->serial_no)) {
                $project->serial_no = app(GenerateNextProjectSerialNo::class)->handle();
                $project->serialAutoAssigned = true;
            }
            if (blank($project->project_code)) {
                $project->project_code = \App\Crs\Support\ProjectCode::generate($project);
                $project->projectCodeAutoAssigned = filled($project->project_code);
            }

        });

        static::saved(fn() => app(\App\Crs\Services\DashboardMetricsService::class)->clearCache());
        static::deleted(fn() => app(\App\Crs\Services\DashboardMetricsService::class)->clearCache());
        static::restored(fn() => app(\App\Crs\Services\DashboardMetricsService::class)->clearCache());
    }

    public static function clearBadgeCache(): void
    {
        cache()->forget('projects_explore_tab_counts');
    }

    /** @return array{recent: int, ongoing: int, pre_approval: int} */
    public static function exploreTabCounts(): array
    {
        return cache()->remember('projects_explore_tab_counts', now()->addHour(), function (): array {
            $counts = static::query()->notDraft()->toBase()
                ->selectRaw('COUNT(CASE WHEN created_at >= ? THEN 1 END) AS recent', [now()->subDays(7)])
                ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) AS ongoing', [ProjectStatus::Ongoing->value])
                ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) AS pre_approval', [ProjectStatus::PreApproval->value])
                ->first();

            return [
                'recent' => (int) $counts->recent,
                'ongoing' => (int) $counts->ongoing,
                'pre_approval' => (int) $counts->pre_approval,
            ];
        });
    }

    /** True when the serial was generated automatically for this insert. */
    protected bool $serialAutoAssigned = false;

    /** True when the program code was generated automatically for this save. */
    protected bool $projectCodeAutoAssigned = false;

    /**
     * Two users creating projects at the same moment could get the same generated serial;
     * the unique index then rejected the second save with an SQL error (BUG-050).
     * If an auto-generated serial collides, generate the next one and retry (max 3 times).
     */
    public function save(array $options = []): bool
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return parent::save($options);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                $serialClash = !$this->exists && $this->serialAutoAssigned && str_contains($e->getMessage(), 'serial_no');
                $codeClash = $this->projectCodeAutoAssigned && str_contains($e->getMessage(), 'project_code');
                if ((!$serialClash && !$codeClash) || $attempt >= 3) {
                    throw $e;
                }
                if ($serialClash) {
                    $this->serial_no = null;
                    $this->serialAutoAssigned = false;
                }
                if ($codeClash) {
                    $this->project_code = null; // regenerated with the next number by the saving hook
                    $this->projectCodeAutoAssigned = false;
                }
            }
        }
    }

    protected function getDirtyForUpdate(): array
    {
        $dirty = parent::getDirtyForUpdate();

        if (array_key_exists('status', $dirty) || array_key_exists('sub_phase', $dirty)) {
            // Write the validated pair in one statement, including when only one value changed.
            $dirty['status'] = $this->status?->value;
            $dirty['sub_phase'] = $this->sub_phase?->value;
        }

        return $dirty;
    }

    public function donationChildCategory(): BelongsTo
    {
        return $this->belongsTo(DonationCategory::class, 'donation_child_category_id');
    }

    public function donationChildCategoryIds(): array
    {
        $value = $this->donation_child_category_id;
        $ids = is_string($value) ? json_decode($value, true) : $value;

        return array_values(array_filter((array) $ids, 'is_numeric'));
    }

    public function donationChildCategoryNames(): ?string
    {
        $ids = $this->donationChildCategoryIds();

        return $ids ? DonationCategory::whereIn('id', $ids)->orderBy('name')->pluck('name')->implode(', ') : null;
    }
    public function donationSubCategory(): BelongsTo
    {
        return $this->belongsTo(DonationCategory::class, 'donation_sub_category_id');
    }
    public function donationCategory(): BelongsTo
    {
        return $this->belongsTo(DonationCategory::class, 'donation_category_id');
    }

    /**
     * Impact columns that exist with the same meaning on both nationality_project
     * (per-nationality breakdown entered in the form) and projects (used by reports).
     */
    /**
     * Per nationality row: male + female when a breakdown exists, otherwise the stored
     * total (older rows and imports may hold only a total). Summed per project.
     */
    public const NATIONALITY_TOTALS_SQL =
        'COALESCE(SUM(CASE WHEN COALESCE(boys,0) + COALESCE(girls,0) > 0 THEN COALESCE(boys,0) + COALESCE(girls,0) ELSE COALESCE(total_children,0) END), 0) as total_children, '
        . 'COALESCE(SUM(CASE WHEN COALESCE(elderly_male,0) + COALESCE(elderly_female,0) > 0 THEN COALESCE(elderly_male,0) + COALESCE(elderly_female,0) ELSE COALESCE(total_elderly,0) END), 0) as total_elderly, '
        . 'COALESCE(SUM(CASE WHEN COALESCE(adult_male,0) + COALESCE(adult_female,0) > 0 THEN COALESCE(adult_male,0) + COALESCE(adult_female,0) ELSE COALESCE(total_adults,0) END), 0) as total_adults';

    public const IMPACT_TOTAL_COLUMNS = [
        'families_households',
        'individuals',
        'boys',
        'girls',
        'elderly_male',
        'elderly_female',
        'adult_male',
        'adult_female',
        'mothers_and_newborns',
        'animals',
        'orphans',
        'shelter',
        'masjid',

        'meat_protein',
        'food_parcel',
        'calories',
        'meals',

        'wells',
        'water_truck',
        'water_bottles',
        'liters',
        'consultations',
        'surgeries',
        'trainees',
    ];

    /**
     * Copy the sums of the nationality rows onto the project row (BUG-008).
     * The form only wrote the breakdown to nationality_project, so every total the
     * reports read (total_beneficiaries, total_children, individuals, meals, ...)
     * stayed 0 / empty.
     */
    public function syncImpactTotalsFromNationalities(): void
    {
        $select = collect(self::IMPACT_TOTAL_COLUMNS)
            ->map(fn($c) => "COALESCE(SUM({$c}), 0) as {$c}")
            ->implode(', ');

        $sums = (array) DB::table('nationality_project')
            ->where('project_id', $this->getKey())
            ->selectRaw($select)
            ->first();

        foreach (self::IMPACT_TOTAL_COLUMNS as $column) {
            $this->{$column} = $sums[$column] ?? 0;
        }
        $this->total_beneficiaries = $sums['individuals'] ?? 0;

        // Sum the per-nationality totals (not boys + girls): some rows hold only a total.
        $totals = (array) DB::table('nationality_project')
            ->where('project_id', $this->getKey())
            ->selectRaw(self::NATIONALITY_TOTALS_SQL)
            ->first();
        $this->total_children = (int) ($totals['total_children'] ?? 0);
        $this->total_elderly = (int) ($totals['total_elderly'] ?? 0);
        $this->total_adults = (int) ($totals['total_adults'] ?? 0);

        // Quiet save: these derived numbers should not add a second audit-log entry.
        $this->saveQuietly();
    }

    public function scopeNotDraft(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('status', '!=', ProjectStatus::Draft)
                ->orWhereNull('status');
        });
    }

    /**
     * city_new: stored as JSON array for multiple city selection from package.
     */
    protected function cityNew(): Attribute
    {
        return Attribute::make(
            get: fn(?string $value) => $value === null || $value === ''
                ? []
                : (str_starts_with(trim($value), '[') ? json_decode($value, true) ?? [] : []),
            set: fn($value) => is_array($value) ? json_encode(array_values($value)) : null,
        );
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function subCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'sub_category_id');
    }

    public function childCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'child_category_id');
    }

    public function goals()
    {
        return $this->belongsToMany(Goal::class);
    }

    public function beneficiaryTypes()
    {
        return $this->belongsToMany(BeneficiaryType::class, 'beneficiary_project');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty();
    }

    public static function yearsList(): array
    {
        $driver = DB::connection()->getDriverName();

        $yearExpression = match ($driver) {
            'sqlite' => "CAST(strftime('%Y', start_date) AS INTEGER)",
            'pgsql' => 'EXTRACT(YEAR FROM start_date)',
            default => 'YEAR(start_date)',
        };

        return static::query()
            ->whereNotNull('start_date')
            ->selectRaw($yearExpression . ' as year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year', 'year')
            ->mapWithKeys(fn($year) => [(int) $year => (int) $year])
            ->toArray();
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ProgramComment::class, 'program_id');
    }

    public function discussionSubscriptions(): HasMany
    {
        return $this->hasMany(ProgramDiscussionSubscription::class, 'program_id');
    }

    public function nationalities()
    {
        return $this->belongsToMany(
            Nationality::class,
            'nationality_project',
            'project_id',
            'nationality_code',
            'id',
            'code'
        )->using(NationalityProject::class); // Links the custom pivot model for imports and syncs
    }

    public function nationalityImpactRows(): HasMany
    {
        return $this->hasMany(NationalityProject::class)->orderBy('id');
    }


    public function getTotalSectionsAttribute(): int
    {
        // 6 main sections: Basic Info, Compliance, Financial, Classification, Impact, Documentation
        return 6;
    }

    /**
     * Dynamically count how many sections have their required fields completed.
     */
    public function getCompletedSectionsAttribute(): int
    {
        $completed = 0;

        // 1. Basic Info Section
        if ($this->sub_code && $this->title && $this->start_date && $this->end_date && $this->country && $this->donate_type) {
            $completed++;
        }

        // 2. Compliance Section
        if ($this->proposal || $this->mou_fa || $this->report || $this->interim_report || $this->interim_report_due_date || $this->completion_report_due_date) {
            $completed++;
        }

        // 3. Financial Section
        if ($this->donor_cost !== null && $this->cost_per_unit !== null) {
            $completed++;
        }

        // 4. Classification Section
        if ($this->category_id && $this->project_type && $this->program_duration) {
            $completed++;
        }

        // 5. Impact Section (checks pivot table entries)
        $hasImpactRows = array_key_exists('has_impact_rows', $this->attributes)
            ? (bool) $this->attributes['has_impact_rows']
            : DB::table('nationality_project')->where('project_id', $this->id)->exists();

        if ($hasImpactRows) {
            $completed++;
        }

        // 6. Documentation & Notes Section
        if ($this->documents_link || $this->media_link || $this->air_link || $this->program_report_link || $this->notes) {
            $completed++;
        }

        return $completed;
    }

    /**
     * Calculate dynamic completion percentage.
     */
    public function getProgressPercentageAttribute(): int
    {
        $total = $this->total_sections;

        if ($total === 0) {
            return 0;
        }

        return (int) round(($this->completed_sections / $total) * 100);
    }
}
