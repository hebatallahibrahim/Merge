<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Donation\Models\Donation;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Filament\Pages\Reports\NewReport;
use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Resources\Donations\Pages\ViewDonation;
use App\Filament\Resources\Donations\RelationManagers\ProjectsRelationManager;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Projects\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\IssuesRelationManager;
use App\Filament\Resources\Projects\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\TechnicalChangesRelationManager;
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
 * The client's Finance workflow (28 November 2026): Finance sees every
 * project and donation in full, changes only the money, and reviews the
 * project's documents, issues and change requests without altering them.
 */
class FinancePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);

        $this->finance = User::factory()->create(['role' => UserRole::Finance]);
        $this->actingAs($this->finance);
    }

    private function project(array $attributes = []): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => 'construction',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            'contracted_amount' => 8000,
            'amount_received' => 6000,
            ...$attributes,
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    private function tab(string $manager, Project $project): mixed
    {
        return Livewire::test($manager, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);
    }

    public function test_only_finance_among_working_roles_is_kept_off_project_work(): void
    {
        $this->assertFalse(UserRole::Finance->worksOnProjects());
        $this->assertFalse(UserRole::Viewer->worksOnProjects());

        foreach ([UserRole::Administrator, UserRole::Operations, UserRole::Engineering, UserRole::Programmes, UserRole::DonorCare] as $role) {
            $this->assertTrue($role->worksOnProjects(), $role->value);
        }
    }

    public function test_finance_sets_the_financial_details_from_the_project_page(): void
    {
        $project = $this->project();

        Livewire::test(ViewProject::class, ['record' => $project->getKey()])
            ->assertActionVisible('financialDetails')
            ->assertActionHidden('edit')
            ->callAction('financialDetails', ['approved_budget' => 9000, 'admin_fee' => 450, 'donor_restriction' => 'Water only'])
            ->assertHasNoActionErrors();

        $project->refresh();
        $this->assertSame(9000.0, (float) $project->approved_budget);
        $this->assertSame(450.0, (float) $project->admin_fee);
        $this->assertSame('Water only', $project->donor_restriction);
        $this->assertSame($this->finance->getKey(), (int) $project->budget_approved_by);
    }

    public function test_operations_edits_the_record_but_not_the_money(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));

        Livewire::test(ViewProject::class, ['record' => $this->project()->getKey()])
            ->assertActionVisible('edit')
            ->assertActionHidden('financialDetails');
    }

    public function test_finance_reviews_documents_issues_and_change_requests_without_changing_them(): void
    {
        $project = $this->project();

        $this->tab(DocumentsRelationManager::class, $project)->assertActionHidden(TestAction::make('create')->table());
        $this->tab(IssuesRelationManager::class, $project)->assertActionHidden(TestAction::make('raise')->table());
        $this->tab(TechnicalChangesRelationManager::class, $project)->assertActionHidden(TestAction::make('create')->table());

        // The money is still Finance's to change.
        $this->tab(PaymentsRelationManager::class, $project)->assertActionVisible(TestAction::make('budget')->table());
    }

    public function test_operations_still_files_documents_and_raises_issues(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));
        $project = $this->project();

        $this->tab(DocumentsRelationManager::class, $project)->assertActionVisible(TestAction::make('create')->table());
        $this->tab(IssuesRelationManager::class, $project)->assertActionVisible(TestAction::make('raise')->table());
        $this->tab(TechnicalChangesRelationManager::class, $project)->assertActionVisible(TestAction::make('create')->table());
    }

    public function test_finance_opens_a_donation_and_sees_the_wells_it_pays_for(): void
    {
        $donation = DB::table('donations')->insertGetId([
            'reference' => 'DON-2026-07777',
            'donor_name' => 'A donor',
            'amount' => 7000,
            'currency' => 'USD',
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $project = $this->project(['donation_id' => $donation]);

        $this->get(DonationResource::getUrl('view', ['record' => $donation]))
            ->assertOk()
            ->assertSee('DON-2026-07777');

        // Reviewing, not editing: the donor's record stays as it was.
        $this->get(DonationResource::getUrl('edit', ['record' => $donation]))->assertForbidden();
        Livewire::test(ViewDonation::class, ['record' => $donation])->assertActionHidden('edit');

        Livewire::test(ProjectsRelationManager::class, ['ownerRecord' => Donation::find($donation), 'pageClass' => ViewDonation::class])
            ->assertCanSeeTableRecords([$project]);

        $this->assertNotNull(ProjectResource::getUrl('view', ['record' => $project]));
    }

    /** Step 8 of the client's Finance workflow: financial and project reports. */
    public function test_finance_opens_reports_from_the_start(): void
    {
        $this->get(NewReport::getUrl())->assertOk();

        // Someone in Finance from before the tick existed gets it too.
        $earlier = User::factory()->create(['role' => UserRole::Finance]);
        DB::table('users')->where('id', $earlier->id)->update(['staff_permissions' => json_encode([StaffPermission::DecideCostChanges->value])]);

        (require database_path('migrations/2026_12_01_000100_tick_reports_for_finance.php'))->up();

        $this->assertEqualsCanonicalizing(
            [StaffPermission::DecideCostChanges->value, StaffPermission::ViewReports->value],
            $earlier->refresh()->staff_permissions,
        );
        $this->actingAs($earlier)->get(NewReport::getUrl())->assertOk();
    }
}
