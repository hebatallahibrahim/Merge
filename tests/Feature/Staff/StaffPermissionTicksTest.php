<?php

declare(strict_types=1);

namespace Tests\Feature\Staff;

use App\Domain\Engineering\Actions\ApproveEngineeringStage;
use App\Domain\Engineering\Actions\DecideChangeRequest;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\TechnicalChange;
use App\Domain\Project\Actions\ReopenArchivedProject;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\EngineeringStagesRelationManager;
use App\Filament\Resources\Staff\Pages\ManageStaff;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Who signs each gate, decides each kind of change request and reopens an
 * archived well are ticks on each person (29 November 2026), so the
 * client sets them on the Staff screen instead of a fixed role matrix.
 */
class StaffPermissionTicksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);
    }

    private function staff(UserRole $role, ?array $ticks = null): User
    {
        return User::factory()->create(['role' => $role, ...($ticks === null ? [] : ['staff_permissions' => $ticks])]);
    }

    private function project(): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => 'construction',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    private function gate(Project $project, EngineeringStage $stage): ProjectEngineeringStage
    {
        return $project->engineeringStages()->where('stage', $stage->value)->firstOrFail();
    }

    private function change(string $type): TechnicalChange
    {
        return TechnicalChange::create([
            'project_id' => $this->project()->id,
            'change_type' => $type,
            'original_specification' => 'As approved',
            'revised_specification' => 'As proposed',
            'technical_justification' => 'Site conditions differ.',
            'status' => TechnicalChange::PENDING,
        ]);
    }

    public function test_new_staff_start_with_what_their_role_always_did(): void
    {
        $engineering = $this->staff(UserRole::Engineering);
        $this->assertTrue($engineering->hasStaffPermission(StaffPermission::SignFeasibilityDecision));
        $this->assertTrue($engineering->hasStaffPermission(StaffPermission::DecideDesignChanges));
        $this->assertFalse($engineering->hasStaffPermission(StaffPermission::DecideCostChanges));

        $finance = $this->staff(UserRole::Finance);
        $this->assertSame([StaffPermission::DecideCostChanges->value, StaffPermission::ViewReports->value], $finance->staff_permissions);

        $operations = $this->staff(UserRole::Operations);
        $this->assertTrue($operations->hasStaffPermission(StaffPermission::SignPermitsAndApprovals));
        $this->assertFalse($operations->hasStaffPermission(StaffPermission::SignFeasibilityDecision));
        $this->assertFalse($operations->hasStaffPermission(StaffPermission::ReopenArchived));

        $this->assertSame([], $this->staff(UserRole::Viewer)->staff_permissions);
        $this->assertTrue($this->staff(UserRole::Administrator)->hasStaffPermission(StaffPermission::ReopenArchived));
    }

    public function test_the_tick_decides_who_signs_a_gate_not_the_role(): void
    {
        $gate = $this->gate($this->project(), EngineeringStage::FeasibilityDecision);
        $approve = app(ApproveEngineeringStage::class);

        // An engineer with the tick taken off no longer signs it.
        $this->assertFalse($approve->mayApprove($gate, $this->staff(UserRole::Engineering, [])));

        // Someone in Programmes ticked for it does, and sees the button.
        $programmes = $this->staff(UserRole::Programmes, [StaffPermission::SignFeasibilityDecision->value]);
        $this->assertTrue($approve->mayApprove($gate, $programmes));

        $this->actingAs($programmes);
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $gate->project, 'pageClass' => ViewProject::class])
            ->assertActionVisible(TestAction::make('approve')->table($gate))
            ->assertActionHidden(TestAction::make('approve')->table($this->gate($gate->project, EngineeringStage::PermitsAndApprovals)));
    }

    public function test_a_viewer_stays_read_only_whatever_is_ticked(): void
    {
        $viewer = $this->staff(UserRole::Viewer, [StaffPermission::SignFeasibilityDecision->value, StaffPermission::DecideSiteChanges->value]);

        $this->assertFalse(app(ApproveEngineeringStage::class)->mayApprove($this->gate($this->project(), EngineeringStage::FeasibilityDecision), $viewer));
        $this->assertFalse(DecideChangeRequest::mayDecide($this->change('site'), $viewer));
    }

    public function test_the_tick_decides_who_decides_each_kind_of_change(): void
    {
        $cost = $this->change('cost');

        $this->assertTrue(DecideChangeRequest::mayDecide($cost, $this->staff(UserRole::Finance)));
        $this->assertFalse(DecideChangeRequest::mayDecide($cost, $this->staff(UserRole::Finance, [])));
        $this->assertTrue(DecideChangeRequest::mayDecide($cost, $this->staff(UserRole::Programmes, [StaffPermission::DecideCostChanges->value])));
        $this->assertFalse(DecideChangeRequest::mayDecide($this->change('site'), $this->staff(UserRole::Programmes, [StaffPermission::DecideCostChanges->value])));
    }

    public function test_reopening_an_archived_well_can_be_given_to_someone(): void
    {
        $this->assertFalse(ReopenArchivedProject::mayReopen($this->staff(UserRole::Operations)));
        $this->assertTrue(ReopenArchivedProject::mayReopen($this->staff(UserRole::Operations, [StaffPermission::ReopenArchived->value])));
    }

    public function test_the_staff_form_ticks_the_role_defaults_and_saves_every_group(): void
    {
        $this->actingAs($this->staff(UserRole::Administrator));

        Livewire::test(ManageStaff::class)
            ->mountAction('create')
            ->fillForm(['role' => UserRole::Finance->value])
            ->assertSchemaStateSet(['permissions_changes' => [StaffPermission::DecideCostChanges->value]], 'mountedActionSchema0')
            ->fillForm([
                'name' => 'New finance officer',
                'email' => 'finance-officer@example.test',
                'password' => 'a-long-password',
                'permissions_reports' => [StaffPermission::ViewReports->value],
                'permissions_changes' => [StaffPermission::DecideCostChanges->value, StaffPermission::DecideScheduleChanges->value],
                'permissions_gates' => [],
                'permissions_projects' => [],
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $created = User::where('email', 'finance-officer@example.test')->sole();
        $this->assertEqualsCanonicalizing(
            [StaffPermission::ViewReports->value, StaffPermission::DecideCostChanges->value, StaffPermission::DecideScheduleChanges->value],
            $created->staff_permissions,
        );

        // Editing one group keeps the others.
        Livewire::test(ManageStaff::class)
            ->callTableAction('edit', $created, data: ['permissions_projects' => [StaffPermission::ReopenArchived->value]])
            ->assertHasNoTableActionErrors();

        $this->assertEqualsCanonicalizing(
            [StaffPermission::ViewReports->value, StaffPermission::DecideCostChanges->value, StaffPermission::DecideScheduleChanges->value, StaffPermission::ReopenArchived->value],
            $created->refresh()->staff_permissions,
        );
    }

    public function test_everyone_already_on_the_system_keeps_what_they_could_do(): void
    {
        $engineer = $this->staff(UserRole::Engineering);
        DB::table('users')->where('id', $engineer->id)->update(['staff_permissions' => json_encode(['reports.view'])]);
        $partner = User::factory()->create(['role' => UserRole::Partner]);

        (require database_path('migrations/2026_11_29_000100_tick_staff_permissions_from_roles.php'))->up();

        $ticks = $engineer->refresh()->staff_permissions;
        $this->assertContains('reports.view', $ticks);
        $this->assertContains(StaffPermission::SignFeasibilityDecision->value, $ticks);
        $this->assertContains(StaffPermission::DecideDesignChanges->value, $ticks);
        $this->assertNull($partner->refresh()->staff_permissions);
    }

    public function test_only_engineering_waves_a_gate_through_as_not_applicable(): void
    {
        $project = $this->project();
        $permits = $this->gate($project, EngineeringStage::PermitsAndApprovals);

        // Operations signs the permits gate by default, but may not skip it.
        $this->actingAs($this->staff(UserRole::Operations));
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertActionVisible(TestAction::make('approve')->table($permits))
            ->assertActionHidden(TestAction::make('notApplicable')->table($permits));

        $this->actingAs($this->staff(UserRole::Engineering));
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertActionVisible(TestAction::make('notApplicable')->table($permits));
    }
}
