<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Report\Models\ReportPreset;
use App\Domain\Report\Models\ReportRun;
use App\Domain\Report\Support\WellReport;
use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Filament\Pages\Reports\NewReport;
use App\Filament\Resources\ReportPresets\Pages\ManageReportPresets;
use App\Filament\Resources\ReportRuns\Pages\ManageReportRuns;
use App\Filament\Resources\Staff\Pages\ManageStaff;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * The report builder brought over from the Baitulmaal CRS (25 November
 * 2026): who may use it, the report itself, drafts, ready reports, the
 * history and the Excel file.
 */
class ReportBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
    }

    private function well(string $iso, array $attributes = []): Project
    {
        return Project::create([
            'project_id' => 'P-'.$iso.'-'.random_int(10000, 99999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', $iso)->value('id'),
            'status' => 'construction',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            ...$attributes,
        ]);
    }

    private function staff(UserRole $role, array $permissions = []): User
    {
        return User::factory()->create(['role' => $role, 'staff_permissions' => $permissions]);
    }

    public function test_reports_are_open_to_administrators_and_to_whoever_is_given_them(): void
    {
        $this->assertTrue($this->staff(UserRole::Administrator)->hasStaffPermission(StaffPermission::ManageReports));
        $this->assertFalse($this->staff(UserRole::Operations)->hasStaffPermission(StaffPermission::ViewReports));
        $this->assertTrue($this->staff(UserRole::Viewer, ['reports.view'])->hasStaffPermission(StaffPermission::ViewReports));
        // Managing reports includes running them.
        $this->assertTrue($this->staff(UserRole::Finance, ['reports.manage'])->hasStaffPermission(StaffPermission::ViewReports));
        // A partner never, whatever is saved on it.
        $this->assertFalse(User::factory()->create(['role' => UserRole::Partner, 'staff_permissions' => ['reports.view']])->hasStaffPermission(StaffPermission::ViewReports));

        $this->actingAs($this->staff(UserRole::Operations));
        $this->get(NewReport::getUrl())->assertForbidden();

        $this->actingAs($this->staff(UserRole::Operations, ['reports.view']));
        $this->get(NewReport::getUrl())->assertOk()->assertSee('Generate New')->assertSee('Save as Draft');
    }

    public function test_an_administrator_gives_the_permission_by_ticking_it_on_the_staff_member(): void
    {
        $this->actingAs($this->staff(UserRole::Administrator));
        $finance = $this->staff(UserRole::Finance);

        Livewire::test(ManageStaff::class)
            // The Staff form groups the ticks; reports are their own group.
            ->callTableAction('edit', $finance, data: ['permissions_reports' => ['reports.view']])
            ->assertHasNoTableActionErrors();

        $this->assertTrue($finance->refresh()->hasStaffPermission(StaffPermission::ViewReports));
    }

    public function test_a_report_filters_the_wells_shows_the_chosen_columns_and_is_logged(): void
    {
        $user = $this->staff(UserRole::Operations, ['reports.view']);
        $this->actingAs($user);

        $pk = $this->well('PK', ['district' => 'Tharparkar']);
        $other = $this->well(Country::where('iso_code', '!=', 'PK')->value('iso_code'));

        Livewire::test(NewReport::class)
            ->fillForm([
                'title' => 'Pakistan wells',
                'country_id' => $pk->country_id,
                'columns_basic_info' => ['project_id', 'district'],
                'columns_dates_tracking' => [],
                'columns_financial' => [],
            ])
            ->call('generate')
            ->assertSet('generated', true)
            ->assertCanSeeTableRecords([$pk])
            ->assertCanNotSeeTableRecords([$other])
            ->assertSee('Tharparkar');

        $run = ReportRun::sole();
        $this->assertSame('Pakistan wells', $run->title);
        $this->assertSame(['project_id', 'district'], $run->columns);
        $this->assertSame(1, $run->results_count);
        $this->assertSame($user->id, $run->user_id);
    }

    public function test_a_ready_report_asks_for_its_own_filters(): void
    {
        $this->actingAs($this->staff(UserRole::Operations, ['reports.view']));
        $annual = ReportPreset::where('name', 'Annual report')->sole();

        $this->get(NewReport::getUrl(['preset' => $annual->id]))->assertOk()->assertSee('Year received');

        Livewire::withQueryParams(['preset' => $annual->id])
            ->test(NewReport::class)
            ->assertFormFieldExists('year')
            ->assertFormFieldDoesNotExist('well_type_id')
            ->fillForm(['year' => null])
            ->call('generate')
            ->assertHasErrors(['data.year' => 'required'])
            ->assertSet('generated', false);
    }

    public function test_a_draft_is_saved_reopened_and_deleted_by_its_owner_only(): void
    {
        $owner = $this->staff(UserRole::Operations, ['reports.view']);
        $this->actingAs($owner);
        $country = Country::where('iso_code', 'PK')->value('id');

        Livewire::test(NewReport::class)
            ->fillForm(['title' => 'My check', 'country_id' => $country, 'columns_basic_info' => ['project_id', 'country']])
            ->callAction('saveDraft', data: ['name' => 'Pakistan check']);

        $draft = ReportPreset::where('kind', ReportPreset::DRAFT)->sole();
        $this->assertSame('Pakistan check', $draft->name);
        $this->assertFalse($draft->is_global);
        $this->assertEquals($country, $draft->filters['country_id']);
        $this->assertContains('country', $draft->columns);

        Livewire::withQueryParams(['preset' => $draft->id])
            ->test(NewReport::class)
            ->assertSchemaStateSet(['country_id' => $country, 'title' => 'My check'], 'form')
            ->assertActionVisible('delete');

        // Someone else cannot open it.
        $this->actingAs($this->staff(UserRole::Finance, ['reports.view']));
        Livewire::withQueryParams(['preset' => $draft->id])->test(NewReport::class)->assertSet('presetId', null);

        $this->actingAs($owner);
        Livewire::withQueryParams(['preset' => $draft->id])->test(NewReport::class)->callAction('delete');
        $this->assertModelMissing($draft);
    }

    public function test_only_someone_who_manages_reports_shares_a_ready_report(): void
    {
        $this->actingAs($this->staff(UserRole::Operations, ['reports.view']));

        Livewire::test(ManageReportPresets::class)
            ->callAction('create', data: ['name' => 'Mine', 'visible_filters' => ['country_id'], 'is_global' => true])
            ->assertHasNoActionErrors();

        $this->assertFalse(ReportPreset::where('name', 'Mine')->sole()->is_global);

        $this->actingAs($this->staff(UserRole::Administrator));

        Livewire::test(ManageReportPresets::class)
            ->callAction('create', data: ['name' => 'Shared', 'visible_filters' => ['country_id'], 'is_global' => true])
            ->assertHasNoActionErrors();

        $this->assertTrue(ReportPreset::where('name', 'Shared')->sole()->is_global);
    }

    public function test_each_person_sees_their_own_history_and_a_manager_sees_all(): void
    {
        $mine = $this->staff(UserRole::Operations, ['reports.view']);
        $theirs = $this->staff(UserRole::Finance, ['reports.view']);
        $a = ReportRun::create(['user_id' => $mine->id, 'title' => 'Mine', 'filters' => [], 'columns' => ['project_id']]);
        $b = ReportRun::create(['user_id' => $theirs->id, 'title' => 'Theirs', 'filters' => [], 'columns' => ['project_id']]);

        $this->actingAs($mine);
        Livewire::test(ManageReportRuns::class)->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b]);

        $this->actingAs($this->staff(UserRole::Programmes, ['reports.manage']));
        Livewire::test(ManageReportRuns::class)->assertCanSeeTableRecords([$a, $b]);
    }

    public function test_the_excel_file_has_the_chosen_columns_in_order(): void
    {
        $well = $this->well('PK', ['village' => 'Mithi']);

        $response = WellReport::download('Test', ['country_id' => $well->country_id], ['village', 'project_id']);
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $path = tempnam(sys_get_temp_dir(), 'wms').'.xlsx';
        file_put_contents($path, $content);
        $sheet = IOFactory::load($path)->getActiveSheet();

        // Listed order, not the order they were ticked in.
        $this->assertSame('Project ID', $sheet->getCell('A1')->getValue());
        $this->assertSame('Village', $sheet->getCell('B1')->getValue());
        $this->assertSame('Mithi', $sheet->getCell('B2')->getValue());

        @unlink($path);
    }
}
