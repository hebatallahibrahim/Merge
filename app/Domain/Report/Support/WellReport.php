<?php

declare(strict_types=1);

namespace App\Domain\Report\Support;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Lifecycle\Support\LifecycleDelay;
use App\Domain\Lifecycle\Support\LifecyclePhase;
use App\Domain\Lifecycle\Support\LifecycleSubPhase;
use App\Domain\Lifecycle\Support\StepStatus;
use App\Domain\Lifecycle\Support\WaterWellSteps;
use App\Domain\Payment\Support\ProjectFinances;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use App\Domain\Project\States\Construction;
use App\Domain\Project\States\Contracted;
use App\Domain\Project\States\CountryAssigned;
use App\Domain\Project\States\DonationReceived;
use App\Domain\Project\States\Drilling;
use App\Domain\Project\States\ImplementerAssigned;
use App\Domain\Project\States\Inauguration;
use App\Domain\Project\Support\ProjectTimeline;
use App\Domain\Project\Support\WorkStatus;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The report builder's definition for wells, after the Baitulmaal CRS
 * "New report" (25 November 2026): the filters a report can use and the
 * columns it can show, grouped as tabs, and the Excel file it makes.
 *
 * A filter is a key with a label and its options; a column a key with a
 * label and how to read it from a well. Ready reports and drafts store
 * only these keys, so a column renamed here renames it everywhere.
 */
final class WellReport
{
    /** Shown when a new report is opened, as in the CRS. */
    public const DEFAULT_COLUMNS = ['project_id', 'stage', 'country', 'well_type', 'partner', 'funding', 'received_on'];

    /** Amounts, shown with two decimals on screen. */
    public const MONEY_COLUMNS = ['budget', 'received', 'committed', 'paid', 'expenses', 'spent', 'gap', 'balance'];

    /** How a well came in, in words. */
    public const SOURCES = ['gift' => 'From a gift', 'manual' => 'Entered manually', 'imported' => 'Imported'];

    /**
     * @return array<string, array{label: string, options: ?Closure}>
     *                                                                options null: a free text or year field
     */
    public static function filters(): array
    {
        return [
            'project_id' => ['label' => 'Project ID', 'options' => null],
            'year' => ['label' => 'Year received', 'options' => fn (): array => collect(range((int) date('Y') + 1, 2015))->mapWithKeys(fn (int $y): array => [$y => (string) $y])->all()],
            'country_id' => ['label' => 'Country', 'options' => fn (): array => Country::orderBy('name')->pluck('name', 'id')->all()],
            'well_type_id' => ['label' => 'Well type', 'options' => fn (): array => WellType::orderBy('name')->pluck('name', 'id')->all()],
            'implementer_id' => ['label' => 'Partner', 'options' => fn (): array => Implementer::orderBy('name')->pluck('name', 'id')->all()],
            'status' => ['label' => 'Stage', 'options' => fn (): array => self::stages()],
            'payment_status' => ['label' => 'Funding Status', 'options' => fn (): array => collect(PaymentStatus::cases())->mapWithKeys(fn (PaymentStatus $c): array => [$c->value => $c->label()])->all()],
            'entry_source' => ['label' => 'Source', 'options' => fn (): array => self::SOURCES],
            'project_owner_id' => ['label' => 'Owner', 'options' => fn (): array => User::orderBy('name')->get()->reject(fn (User $u): bool => $u->isPartner())->pluck('name', 'id')->all()],
            'archived' => ['label' => 'Archived', 'options' => fn (): array => ['no' => 'Not archived', 'yes' => 'Archived only']],
            // The Unified Program Lifecycle (1 December 2026).
            'lifecycle_phase' => ['label' => 'Lifecycle phase', 'options' => fn (): array => LifecyclePhase::options()],
            'lifecycle_sub_phase' => ['label' => 'Lifecycle sub-phase', 'options' => fn (): array => collect(LifecycleSubPhase::cases())->mapWithKeys(fn (LifecycleSubPhase $s): array => [$s->value => $s->number().'. '.$s->label()])->all()],
            'lifecycle_step' => ['label' => 'Lifecycle step', 'options' => fn (): array => WaterWellSteps::options()],
            'lifecycle_step_status' => ['label' => 'Step status', 'options' => fn (): array => StepStatus::options()],
        ];
    }

    /** @return array<string, string> */
    public static function filterLabels(): array
    {
        return array_map(fn (array $f): string => $f['label'], self::filters());
    }

    /** @return array<string, string> stage value => label */
    public static function stages(): array
    {
        $stages = [];

        foreach ([DonationReceived::class, CountryAssigned::class, ImplementerAssigned::class, Contracted::class, Drilling::class, Construction::class, Inauguration::class, Closed::class, Cancelled::class] as $state) {
            $stages[$state::getMorphClass()] = (new $state(new Project))->label();
        }

        return $stages;
    }

    /**
     * The columns, by tab.
     *
     * @return array<string, array<string, array{label: string, value: Closure(Project): mixed}>>
     */
    public static function columnGroups(): array
    {
        $money = fn (string $key): Closure => fn (Project $p): mixed => ProjectFinances::of($p)[$key];

        return [
            'Basic info' => [
                'project_id' => ['label' => 'Project ID', 'value' => fn (Project $p) => $p->project_id],
                'stage' => ['label' => 'Stage', 'value' => fn (Project $p) => $p->status->label()],
                'work_status' => ['label' => 'Status', 'value' => fn (Project $p) => WorkStatus::of($p)->label()],
                'country' => ['label' => 'Country', 'value' => fn (Project $p) => $p->country?->name],
                'district' => ['label' => 'District', 'value' => fn (Project $p) => $p->district],
                'village' => ['label' => 'Village', 'value' => fn (Project $p) => $p->village],
                'well_type' => ['label' => 'Well type', 'value' => fn (Project $p) => $p->wellType?->name],
                'partner' => ['label' => 'Partner', 'value' => fn (Project $p) => $p->implementer?->name],
                'source' => ['label' => 'Source', 'value' => fn (Project $p) => self::SOURCES[$p->entry_source] ?? $p->entry_source],
                'dedication' => ['label' => 'Dedication', 'value' => fn (Project $p) => $p->dedication],
            ],
            'Dates & tracking' => [
                'received_on' => ['label' => 'Received on', 'value' => fn (Project $p) => $p->created_at?->toDateString()],
                'country_assigned_at' => ['label' => 'Country assigned', 'value' => fn (Project $p) => $p->country_assigned_at?->toDateString()],
                'partner_assigned_at' => ['label' => 'Partner assigned', 'value' => fn (Project $p) => $p->implementer_assigned_at?->toDateString()],
                'stage_target' => ['label' => 'Stage target', 'value' => fn (Project $p) => ProjectTimeline::targetDate($p)?->toDateString()],
                'completed_at' => ['label' => 'Completed', 'value' => fn (Project $p) => $p->completed_at?->toDateString()],
                'closed_at' => ['label' => 'Closed', 'value' => fn (Project $p) => $p->closed_at?->toDateString()],
                'closed_on_time' => ['label' => 'Closed on time', 'value' => fn (Project $p) => $p->closed_on_time === null ? null : ($p->closed_on_time ? 'Yes' : 'No')],
                'archived_at' => ['label' => 'Archived', 'value' => fn (Project $p) => $p->archived_at?->toDateString()],
                'owner' => ['label' => 'Owner', 'value' => fn (Project $p) => $p->projectOwner?->name],
                'next_action' => ['label' => 'Next action', 'value' => fn (Project $p) => $p->next_action],
                'next_action_due' => ['label' => 'Next action due', 'value' => fn (Project $p) => $p->next_action_due?->toDateString()],
            ],
            // Where each well stands, and since when (Unified Program Lifecycle).
            'Lifecycle' => [
                'lifecycle_phase' => ['label' => 'Phase', 'value' => fn (Project $p) => LifecyclePhase::tryFrom((string) $p->lifecycle_phase)?->label()],
                'lifecycle_sub_phase' => ['label' => 'Sub-phase', 'value' => fn (Project $p) => LifecycleSubPhase::tryFrom((string) $p->lifecycle_sub_phase)?->label()],
                'lifecycle_step' => ['label' => 'Step', 'value' => fn (Project $p) => WaterWellSteps::find($p->lifecycle_step)?->label],
                'lifecycle_step_status' => ['label' => 'Step status', 'value' => fn (Project $p) => StepStatus::tryFrom((string) $p->lifecycle_step_status)?->label()],
                'lifecycle_since' => ['label' => 'At step since', 'value' => fn (Project $p) => $p->lifecycle_since?->toDateString()],
                'lifecycle_days' => ['label' => 'Days at step', 'value' => fn (Project $p) => $p->lifecycle_since ? (int) $p->lifecycle_since->diffInDays(now()) : null],
                'lifecycle_delayed' => ['label' => 'Delayed', 'value' => fn (Project $p) => LifecycleDelay::isDelayed($p) ? 'Yes' : 'No'],
            ],
            'Financial' => [
                'funding' => ['label' => 'Funding Status', 'value' => fn (Project $p) => $p->payment_status?->label()],
                'currency' => ['label' => 'Currency', 'value' => $money('currency')],
                'budget' => ['label' => 'Approved Budget', 'value' => $money('budget')],
                'received' => ['label' => 'Funds Received', 'value' => $money('received')],
                'committed' => ['label' => 'Committed Amount', 'value' => $money('committed')],
                'paid' => ['label' => 'Paid to Partner', 'value' => $money('paid')],
                'expenses' => ['label' => 'Other Expenses', 'value' => $money('expenses')],
                'spent' => ['label' => 'Actual Expenditure', 'value' => $money('spent')],
                'gap' => ['label' => 'Funding Gap', 'value' => $money('gap')],
                'balance' => ['label' => 'Available Balance', 'value' => $money('balance')],
                'reconciliation' => ['label' => 'Reconciliation Status', 'value' => fn (Project $p) => $p->reconciliationStatus()->label()],
            ],
            'Engineering' => [
                'actual_depth' => ['label' => 'Depth (m)', 'value' => fn (Project $p) => $p->actual_depth],
                'latitude' => ['label' => 'Latitude', 'value' => fn (Project $p) => $p->latitude],
                'longitude' => ['label' => 'Longitude', 'value' => fn (Project $p) => $p->longitude],
                'contractor' => ['label' => 'Contractor', 'value' => fn (Project $p) => $p->contractor_name],
                'engineer' => ['label' => 'Engineer', 'value' => fn (Project $p) => $p->engineer?->name],
            ],
        ];
    }

    /** @return array<string, array{label: string, value: Closure(Project): mixed}> */
    public static function columns(): array
    {
        return array_merge(...array_values(self::columnGroups()));
    }

    /**
     * The chosen columns that still exist, in the order they are listed.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public static function validColumns(array $keys): array
    {
        return array_values(array_intersect(array_keys(self::columns()), $keys));
    }

    /**
     * The wells a report covers. Every filter left empty is ignored.
     *
     * @param  array<string, mixed>  $filters
     */
    public static function query(array $filters): Builder
    {
        $query = Project::query()->with(['country', 'wellType', 'implementer', 'projectOwner', 'engineer']);

        foreach ($filters as $key => $value) {
            if (blank($value)) {
                continue;
            }

            match ($key) {
                'project_id' => $query->where('project_id', 'like', '%'.$value.'%'),
                'year' => $query->whereYear('created_at', (int) $value),
                'archived' => $value === 'yes' ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at'),
                'country_id', 'well_type_id', 'implementer_id', 'status', 'payment_status', 'entry_source', 'project_owner_id',
                'lifecycle_phase', 'lifecycle_sub_phase', 'lifecycle_step', 'lifecycle_step_status' => $query->where($key, $value),
                default => null,
            };
        }

        return $query;
    }

    /**
     * The report as an Excel file, the chosen columns in order.
     *
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $columns
     */
    public static function download(string $title, array $filters, array $columns): StreamedResponse
    {
        $definitions = self::columns();
        $columns = self::validColumns($columns);

        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Report');
        $sheet->fromArray(array_map(fn (string $k): string => $definitions[$k]['label'], $columns), null, 'A1');
        $row = 2;

        self::query($filters)->orderBy('id')->chunk(200, function ($projects) use ($sheet, $definitions, $columns, &$row) {
            foreach ($projects as $project) {
                $sheet->fromArray(array_map(fn (string $k): mixed => $definitions[$k]['value']($project), $columns), null, "A{$row}", true);
                $row++;
            }
        });

        $name = str($title)->slug()->whenEmpty(fn () => str('wells-report'))->append('-'.today()->toDateString().'.xlsx')->toString();

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
