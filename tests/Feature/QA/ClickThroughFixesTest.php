<?php

declare(strict_types=1);

namespace Tests\Feature\QA;

use App\Domain\Donation\Models\Donation;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Report\Models\ReportPreset;
use App\Domain\Report\Models\ReportRun;
use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Filament\Pages\Reports\NewReport;
use App\Filament\Resources\Donations\Pages\CreateDonation;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\ReportPresets\Pages\ManageReportPresets;
use App\Filament\Resources\Staff\Pages\ManageStaff;
use App\Filament\Resources\StageDurations\Schemas\StageDurationForm;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The defects found when an agent clicked through every screen and role
 * on 25 November 2026, each pinned so it cannot come back.
 */
class ClickThroughFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
    }

    private function well(array $attributes = []): Project
    {
        return Project::create([
            'project_id' => 'P-IH-WSH-2026-'.random_int(10000, 99999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => 'construction',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            ...$attributes,
        ]);
    }

    public function test_someone_who_only_runs_reports_cannot_change_a_shared_ready_report(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Finance, 'staff_permissions' => ['reports.view']]));
        $annual = ReportPreset::where('name', 'Annual report')->sole();

        Livewire::test(ManageReportPresets::class)
            ->assertTableActionHidden('edit', $annual)
            ->assertTableActionHidden('delete', $annual)
            ->assertTableActionVisible('run', $annual);

        $this->assertModelExists($annual);
    }

    public function test_a_viewer_ticked_to_manage_reports_only_runs_them(): void
    {
        $viewer = User::factory()->create(['role' => UserRole::Viewer, 'staff_permissions' => ['reports.manage']]);

        $this->assertTrue($viewer->hasStaffPermission(StaffPermission::ViewReports));
        $this->assertFalse($viewer->hasStaffPermission(StaffPermission::ManageReports));
    }

    public function test_a_project_id_already_in_use_is_a_field_error_not_an_error_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));
        $taken = $this->well(['project_id' => 'BEN-SW-2026-0002']);
        $well = $this->well();

        Livewire::test(EditProject::class, ['record' => $well->getRouteKey()])
            ->fillForm(['project_id' => $taken->project_id])
            ->call('save')
            ->assertHasFormErrors(['project_id' => 'unique']);
    }

    public function test_a_donation_reference_already_in_use_is_a_field_error(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));
        Donation::create(['reference' => 'DON-2026-00001', 'amount' => 100, 'currency' => 'USD', 'quantity' => 1, 'received_at' => now()]);

        Livewire::test(CreateDonation::class)
            ->fillForm(['reference' => 'DON-2026-00001', 'amount' => 100, 'currency' => 'USD', 'quantity' => 1, 'received_at' => now()])
            ->call('create')
            ->assertHasFormErrors(['reference' => 'unique']);
    }

    public function test_run_again_runs_the_report_under_its_ready_report(): void
    {
        $user = User::factory()->create(['role' => UserRole::Operations, 'staff_permissions' => ['reports.view']]);
        $this->actingAs($user);
        $well = $this->well();
        $country = ReportPreset::where('name', 'Country report')->sole();

        $run = ReportRun::create([
            'user_id' => $user->id, 'report_preset_id' => $country->id, 'title' => 'Pakistan this week',
            'filters' => ['country_id' => $well->country_id], 'columns' => ['project_id'],
        ]);

        Livewire::withQueryParams(['run' => $run->id])
            ->test(NewReport::class)
            ->assertSet('presetId', $country->id)
            ->assertSet('generated', true)
            ->assertSet('applied.title', 'Pakistan this week')
            ->assertCanSeeTableRecords([$well]);

        $this->assertSame(2, ReportRun::count());
    }

    public function test_your_own_login_is_not_offered_for_deletion(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator]);
        $other = User::factory()->create(['role' => UserRole::Finance]);
        $this->actingAs($admin);

        Livewire::test(ManageStaff::class)
            ->assertTableActionHidden('delete', $admin)
            ->assertTableActionVisible('delete', $other);
    }

    public function test_bulk_delete_leaves_an_archived_well_alone(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));
        // Only a well still at its first stage may be deleted (audit R-05).
        $first = ['status' => 'donation_received', 'country_id' => null];
        $archived = $this->well([...$first, 'archived_at' => now()]);
        $open = $this->well($first);

        Livewire::test(ListProjects::class)
            ->selectTableRecords([$archived->getKey(), $open->getKey()])
            ->callAction(TestAction::make('delete')->table()->bulk());

        $this->assertModelExists($archived);
        $this->assertModelMissing($open);
    }

    public function test_stage_durations_list_the_stages_in_lifecycle_order(): void
    {
        $this->assertSame(
            ['donation_received', 'country_assigned', 'implementer_assigned', 'contracted', 'drilling', 'construction', 'inauguration'],
            array_keys(StageDurationForm::stages()),
        );
    }
}
