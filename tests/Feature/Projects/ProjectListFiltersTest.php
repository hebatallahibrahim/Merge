<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Actions\RaiseProjectIssue;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\Support\WorkStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The wells list filters the client asked for (November 2026): Source,
 * Stage, Status, Funding, Engineering, Country, Type, Partner, Date.
 */
class ProjectListFiltersTest extends TestCase
{
    use RefreshDatabase;

    private static int $sequence = 0;

    private User $operations;

    private Implementer $hin;

    private Implementer $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);

        $this->hin = Implementer::where('name', 'Help In Need')->firstOrFail();
        $this->other = Implementer::where('name', 'ALDIAA SOCIETY')->firstOrFail();
        $this->operations = User::factory()->create(['role' => UserRole::Operations]);
        $this->actingAs($this->operations);
    }

    private function project(array $attributes = [], bool $stages = true): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-'.str_pad((string) (70000 + ++self::$sequence), 5, '0', STR_PAD_LEFT),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'implementer_id' => $this->hin->id,
            'status' => 'construction',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            ...$attributes,
        ]);

        if ($stages) {
            app(InitialiseEngineeringStages::class)->handle($project);
        }

        return $project->refresh();
    }

    private function gates(Project $project): mixed
    {
        return $project->engineeringStages()->where('is_approval_gate', true);
    }

    public function test_every_filter_the_client_listed_is_on_the_list(): void
    {
        $list = Livewire::test(ListProjects::class);

        foreach (['entry_source', 'status', 'work_status', 'payment_status', 'engineering', 'country_id', 'well_type_id', 'implementer_id', 'received'] as $filter) {
            $list->assertTableFilterExists($filter)->assertTableFilterVisible($filter);
        }
    }

    public function test_source_filters_by_how_the_well_came_in(): void
    {
        $gift = $this->project();
        $manual = $this->project(['entry_source' => 'manual']);
        $imported = $this->project(['entry_source' => 'imported']);

        Livewire::test(ListProjects::class)
            ->filterTable('entry_source', ['manual', 'imported'])
            ->assertCanSeeTableRecords([$manual, $imported])
            ->assertCanNotSeeTableRecords([$gift]);
    }

    public function test_stage_filters_by_the_state_machine_stage(): void
    {
        $drilling = $this->project(['status' => 'drilling']);
        $construction = $this->project(['status' => 'construction']);
        $contracted = $this->project(['status' => 'contracted']);

        Livewire::test(ListProjects::class)
            ->filterTable('status', ['drilling', 'contracted'])
            ->assertCanSeeTableRecords([$drilling, $contracted])
            ->assertCanNotSeeTableRecords([$construction]);
    }

    public function test_status_filter_matches_the_status_column_for_every_value(): void
    {
        $byStatus = [
            WorkStatus::InProgress->value => $this->project(),
            WorkStatus::PendingAction->value => $this->project(['next_action' => 'Send the casing record', 'next_action_owner_id' => $this->operations->id]),
            WorkStatus::Completed->value => $this->project(['status' => 'inauguration', 'next_action' => 'Book the opening', 'next_action_owner_id' => $this->operations->id]),
            WorkStatus::Closed->value => $this->project(['status' => 'closed']),
            WorkStatus::Cancelled->value => $this->project(['status' => 'cancelled']),
            WorkStatus::Archived->value => $this->project(['status' => 'closed', 'archived_at' => now()]),
        ];

        $submitted = $this->project(['next_action' => 'Check it', 'next_action_owner_id' => $this->operations->id]);
        $submitted->engineeringStages()->first()->update(['status' => ProjectEngineeringStage::SUBMITTED]);
        $byStatus[WorkStatus::PendingApproval->value] = $submitted;

        $formWaiting = $this->project();
        FieldFormRecord::create([
            'project_id' => $formWaiting->id, 'form_code' => 'E08', 'form_revision' => '03', 'record_no' => 1,
            'status' => FieldFormRecord::SUBMITTED, 'data' => ['sample_id' => 'S1'],
        ]);

        // On hold beats a stage waiting for approval.
        $held = $this->project();
        $held->engineeringStages()->first()->update(['status' => ProjectEngineeringStage::SUBMITTED]);
        app(RaiseProjectIssue::class)->handle($held, [
            'category' => 'construction', 'priority' => 'high', 'description' => 'Tank stand cracked.', 'blocks_progress' => true,
            'owner_id' => $this->operations->id, 'target_date' => today()->addWeek()->toDateString(),
        ]);
        $byStatus[WorkStatus::OnHold->value] = $held;

        $all = [...array_values($byStatus), $formWaiting];

        foreach (WorkStatus::cases() as $status) {
            // The filter must agree with WorkStatus::of(), the column's source.
            $expected = array_values(array_filter($all, fn (Project $p) => WorkStatus::of(Project::withWorkFacts()->find($p->id)) === $status));
            $this->assertNotEmpty($expected, "No well set up as {$status->value}");

            Livewire::test(ListProjects::class)
                ->filterTable('work_status', [$status->value])
                ->assertCanSeeTableRecords($expected)
                ->assertCanNotSeeTableRecords(array_values(array_filter($all, fn (Project $p) => ! in_array($p, $expected, true))));
        }

        Livewire::test(ListProjects::class)
            ->filterTable('work_status', [WorkStatus::PendingApproval->value])
            ->assertCanSeeTableRecords([$submitted, $formWaiting])
            ->assertCanNotSeeTableRecords([$held]);
    }

    public function test_funding_filters_by_payment_status(): void
    {
        $unfunded = $this->project();
        $full = $this->project(['payment_status' => 'fully_funded']);

        Livewire::test(ListProjects::class)
            ->filterTable('payment_status', ['fully_funded'])
            ->assertCanSeeTableRecords([$full])
            ->assertCanNotSeeTableRecords([$unfunded]);
    }

    public function test_engineering_filters_by_the_approval_gates(): void
    {
        $approved = $this->project();
        $this->gates($approved)->update(['status' => ProjectEngineeringStage::APPROVED]);

        $outstanding = $this->project();

        $submitted = $this->project();
        $this->gates($submitted)->first()->update(['status' => ProjectEngineeringStage::SUBMITTED]);

        $rejected = $this->project();
        $this->gates($rejected)->first()->update(['status' => ProjectEngineeringStage::REJECTED]);

        $none = $this->project(stages: false);

        $this->assertGreaterThan(0, $this->gates($outstanding)->count(), 'The solar well needs approval gates for this test.');

        $all = [$approved, $outstanding, $submitted, $rejected, $none];
        $cases = [
            'approved' => [$approved],
            'outstanding' => [$outstanding, $submitted, $rejected],
            'submitted' => [$submitted],
            'rejected' => [$rejected],
            'none' => [$none],
        ];

        foreach ($cases as $value => $expected) {
            Livewire::test(ListProjects::class)
                ->filterTable('engineering', $value)
                ->assertCanSeeTableRecords($expected)
                ->assertCanNotSeeTableRecords(array_values(array_filter($all, fn (Project $p) => ! in_array($p, $expected, true))));
        }
    }

    public function test_country_type_and_partner_filter_the_list(): void
    {
        $pakistan = $this->project();
        $kenya = $this->project([
            'country_id' => Country::where('iso_code', 'KE')->value('id'),
            'well_type_id' => WellType::where('slug', 'borehole-well')->value('id'),
            'implementer_id' => $this->other->id,
        ]);

        Livewire::test(ListProjects::class)
            ->filterTable('country_id', [Country::where('iso_code', 'KE')->value('id')])
            ->assertCanSeeTableRecords([$kenya])
            ->assertCanNotSeeTableRecords([$pakistan]);

        Livewire::test(ListProjects::class)
            ->filterTable('well_type_id', [WellType::where('slug', 'solar-well')->value('id')])
            ->assertCanSeeTableRecords([$pakistan])
            ->assertCanNotSeeTableRecords([$kenya]);

        Livewire::test(ListProjects::class)
            ->filterTable('implementer_id', [$this->other->id])
            ->assertCanSeeTableRecords([$kenya])
            ->assertCanNotSeeTableRecords([$pakistan]);
    }

    public function test_date_filters_by_the_day_the_well_was_received(): void
    {
        $march = $this->project();
        $march->forceFill(['created_at' => '2026-03-10 09:00:00'])->save();
        $june = $this->project();
        $june->forceFill(['created_at' => '2026-06-15 18:30:00'])->save();
        $october = $this->project();
        $october->forceFill(['created_at' => '2026-10-01 08:00:00'])->save();

        Livewire::test(ListProjects::class)
            ->filterTable('received', ['from' => '2026-04-01', 'until' => '2026-06-15'])
            ->assertCanSeeTableRecords([$june])
            ->assertCanNotSeeTableRecords([$march, $october]);

        Livewire::test(ListProjects::class)
            ->filterTable('received', ['from' => '2026-06-16'])
            ->assertCanSeeTableRecords([$october])
            ->assertCanNotSeeTableRecords([$march, $june]);
    }

    public function test_the_filters_combine(): void
    {
        $kenya = Country::where('iso_code', 'KE')->value('id');

        $match = $this->project(['status' => 'drilling', 'country_id' => $kenya, 'implementer_id' => $this->other->id, 'payment_status' => 'fully_funded']);
        $wrongStage = $this->project(['status' => 'construction', 'country_id' => $kenya, 'implementer_id' => $this->other->id, 'payment_status' => 'fully_funded']);
        $wrongCountry = $this->project(['status' => 'drilling', 'implementer_id' => $this->other->id, 'payment_status' => 'fully_funded']);
        $wrongPartner = $this->project(['status' => 'drilling', 'country_id' => $kenya, 'payment_status' => 'fully_funded']);
        $wrongFunding = $this->project(['status' => 'drilling', 'country_id' => $kenya, 'implementer_id' => $this->other->id]);
        $wrongStatus = $this->project(['status' => 'drilling', 'country_id' => $kenya, 'implementer_id' => $this->other->id, 'payment_status' => 'fully_funded', 'archived_at' => now()]);

        Livewire::test(ListProjects::class)
            ->filterTable('status', ['drilling'])
            ->filterTable('country_id', [$kenya])
            ->filterTable('implementer_id', [$this->other->id])
            ->filterTable('payment_status', ['fully_funded'])
            ->filterTable('work_status', [WorkStatus::InProgress->value])
            ->filterTable('entry_source', ['gift'])
            ->assertCanSeeTableRecords([$match])
            ->assertCanNotSeeTableRecords([$wrongStage, $wrongCountry, $wrongPartner, $wrongFunding, $wrongStatus]);
    }

    public function test_a_partner_still_sees_only_its_own_wells_whatever_the_filters(): void
    {
        $own = $this->project(['status' => 'drilling']);
        $theirs = $this->project(['status' => 'drilling', 'implementer_id' => $this->other->id]);

        $this->actingAs(User::factory()->create(['role' => UserRole::Partner, 'implementer_id' => $this->hin->id]));

        Livewire::test(ListProjects::class)
            // Charity-side filters stay out of a partner's view.
            ->assertTableFilterHidden('implementer_id')
            ->assertTableFilterHidden('payment_status')
            ->assertTableFilterHidden('work_status')
            ->assertTableFilterHidden('entry_source')
            ->assertTableFilterHidden('received')
            ->filterTable('status', ['drilling'])
            ->filterTable('country_id', [Country::where('iso_code', 'PK')->value('id')])
            ->filterTable('engineering', 'outstanding')
            ->assertCanSeeTableRecords([$own])
            ->assertCanNotSeeTableRecords([$theirs]);
    }
}
