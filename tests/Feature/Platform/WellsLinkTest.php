<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Crs\Filament\Resources\ProjectResource as ProgrammeResource;
use App\Crs\Filament\Resources\ProjectResource\Pages\ListProjects;
use App\Crs\Models\Project as Programme;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Models\Project as Well;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\ProjectResource as WellResource;
use App\Models\User;
use App\Platform\Wells\CrsLink;
use App\Platform\Wells\CrsProgrammeWells;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Merge day 4: a well points at the CRS programme that paid for it, the CRS
 * shows a programme's wells read-only, and the well shows its programme.
 */
class WellsLinkTest extends TestCase
{
    use RefreshDatabase;

    private function programme(string $code, string $title = 'Deep water wells, Tharparkar'): Programme
    {
        // Inserted directly: the CRS model numbers new programmes itself.
        $id = DB::table('crs_projects')->insertGetId([
            'project_code' => $code,
            'serial_no' => (string) random_int(1, 999999),
            'sub_code' => 'WSH',
            'title' => $title,
            'donate_type' => 'Cash',
            'award_amount' => 48000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Programme::findOrFail($id);
    }

    private function well(string $code, array $attributes = []): Well
    {
        return Well::create([
            'project_id' => $code,
            'status' => 'drilling',
            'payment_status' => 'ready_for_execution',
            'village' => 'Islamkot',
            // Brought over from the CRS, so it kept the programme's code.
            'entry_source' => 'imported',
            ...$attributes,
        ]);
    }

    private function crsUser(array $permissions, ?UserRole $wellsRole = null): User
    {
        $role = Role::findOrCreate('super_admin', 'web');

        foreach ($permissions as $permission) {
            $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        $user = User::factory()->create(['role' => $wellsRole]);
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_the_programme_code_is_the_well_code_without_its_number(): void
    {
        $this->assertSame('P-PK-WSH-2026-00012', CrsLink::programmeCodeFor('P-PK-WSH-2026-00012'));
        $this->assertSame('P-PK-WSH-2026-00012', CrsLink::programmeCodeFor('P-PK-WSH-2026-00012-2'));
        $this->assertNull(CrsLink::programmeCodeFor('WL-0001'));
        $this->assertNull(CrsLink::programmeCodeFor('P-PK-OLD-2026-X_TMP'));
        $this->assertNull(CrsLink::programmeCodeFor(null));
    }

    public function test_a_well_is_linked_to_its_programme_as_it_is_saved(): void
    {
        $programme = $this->programme('P-PK-WSH-2026-00012');

        $this->assertSame($programme->id, $this->well('P-PK-WSH-2026-00012')->crs_project_id);
        $this->assertSame($programme->id, $this->well('P-PK-WSH-2026-00012-2')->crs_project_id);
        $this->assertNull($this->well('P-IH-WSH-2026-00999')->crs_project_id);
        $this->assertSame(2, $programme->wells()->count());
    }

    public function test_a_well_numbered_by_the_wells_module_is_not_linked_by_code(): void
    {
        // The two systems number apart, so the same code can name different work.
        $this->programme('P-IH-WSH-2026-00001', 'Water well sponsored by a donor');

        $gift = $this->well('P-IH-WSH-2026-00001', ['entry_source' => 'gift']);
        $manual = $this->well('P-IH-WSH-2026-00001-2', ['entry_source' => 'manual']);

        $this->assertNull($gift->crs_project_id);
        $this->assertNull($manual->crs_project_id);

        $this->artisan('wells:link-crs')->expectsOutput('0 wells linked to their CRS programme');
        $this->assertNull($gift->fresh()->crs_project_id);
    }

    public function test_a_link_set_or_cleared_by_hand_is_kept(): void
    {
        $this->programme('P-PK-WSH-2026-00012');
        $other = $this->programme('P-AF-WSH-2026-00044', 'Hand-pump wells, Kunar');

        $chosen = $this->well('P-PK-WSH-2026-00012-1', ['crs_project_id' => $other->id]);
        $this->assertSame($other->id, $chosen->crs_project_id);

        $cleared = $this->well('P-PK-WSH-2026-00012-3');
        $cleared->update(['crs_project_id' => null]);
        $cleared->update(['village' => 'Mithi']);

        $this->assertNull($cleared->fresh()->crs_project_id);
    }

    public function test_the_command_links_older_wells_and_clears_links_to_programmes_that_are_gone(): void
    {
        // Wells saved before their programme came over from the CRS.
        $older = $this->well('P-PK-WSH-2026-00012-1');
        $stale = $this->well('P-AF-WSH-2026-00044');

        // What crs:import-dump --fresh can leave behind. SQLite ignores
        // "foreign keys off" inside the test's transaction, so the check is
        // deferred to a commit that never comes.
        DB::statement('PRAGMA defer_foreign_keys = ON');
        DB::table('projects')->where('id', $stale->id)->update(['crs_project_id' => 9999]);
        $this->assertSame(9999, (int) $stale->fresh()->crs_project_id);

        $pk = $this->programme('P-PK-WSH-2026-00012');
        $af = $this->programme('P-AF-WSH-2026-00044');

        $this->artisan('wells:link-crs')
            ->expectsOutput('2 wells linked to their CRS programme')
            ->assertSuccessful();

        $this->assertSame($pk->id, $older->fresh()->crs_project_id);
        $this->assertSame($af->id, $stale->fresh()->crs_project_id);

        // Nothing left to do on a second run.
        $this->artisan('wells:link-crs')->expectsOutput('0 wells linked to their CRS programme');
    }

    public function test_linking_does_not_mark_wells_as_edited(): void
    {
        $well = $this->well('P-PK-WSH-2026-00012-1');
        DB::table('projects')->where('id', $well->id)->update(['updated_at' => '2026-01-15 09:00:00']);
        $this->programme('P-PK-WSH-2026-00012');

        $this->travelTo(now()->addMonth());
        $this->artisan('wells:link-crs')->expectsOutput('1 wells linked to their CRS programme');

        // Go-live day must not look like an edit to every well.
        $this->assertSame('2026-01-15 09:00:00', DB::table('projects')->where('id', $well->id)->value('updated_at'));
        $this->assertDatabaseMissing('project_field_changes', ['project_id' => $well->id]);
    }

    public function test_a_change_of_programme_is_written_to_the_field_history(): void
    {
        $this->programme('P-PK-WSH-2026-00012');
        $other = $this->programme('P-AF-WSH-2026-00044');
        $well = $this->well('P-PK-WSH-2026-00012');

        $well->update(['crs_project_id' => $other->id]);

        $this->assertDatabaseHas('project_field_changes', [
            'project_id' => $well->id,
            'field' => 'crs_project_id',
            'new_value' => (string) $other->id,
        ]);
    }

    public function test_the_wells_column_counts_done_wells(): void
    {
        $this->assertSame('—', CrsProgrammeWells::countLabel(0, 0));
        $this->assertSame('1 well', CrsProgrammeWells::countLabel(1, 0));
        $this->assertSame('4 wells · 1 done', CrsProgrammeWells::countLabel(4, 1));
        $this->assertSame('6 wells · all done', CrsProgrammeWells::countLabel(6, 6));
    }

    public function test_the_crs_list_shows_wells_and_filters_to_programmes_with_wells(): void
    {
        $wells = $this->programme('P-PK-WSH-2026-00012');
        $food = $this->programme('P-YE-FSN-2026-00031', 'Ramadan food parcels');
        $this->well('P-PK-WSH-2026-00012-1', ['status' => 'closed']);
        $this->well('P-PK-WSH-2026-00012-2');

        $this->actingAs($this->crsUser(['ViewAny:Project', 'View:Project']));
        Filament::setCurrentPanel('crs');

        // The CRS list stays empty until a search or filter is set.
        Livewire::test(ListProjects::class)
            ->searchTable('2026')
            ->assertCanSeeTableRecords([$wells, $food])
            ->assertTableColumnFormattedStateSet('wells_count', '2 wells · 1 done', $wells)
            ->assertTableColumnFormattedStateSet('wells_count', '—', $food)
            ->filterTable('has_wells')
            ->assertCanSeeTableRecords([$wells])
            ->assertCanNotSeeTableRecords([$food]);
    }

    public function test_the_crs_programme_page_lists_its_wells_read_only(): void
    {
        $programme = $this->programme('P-PK-WSH-2026-00012');
        $well = $this->well('P-PK-WSH-2026-00012-2');
        ProjectPayment::create([
            'project_id' => $well->id,
            'direction' => ProjectPayment::DIRECTION_OUT,
            'amount' => 21600,
            'occurred_at' => now(),
        ]);

        $user = $this->crsUser(['ViewAny:Project', 'View:Project', 'Update:Project'], UserRole::Operations);

        $this->actingAs($user)
            ->get(ProgrammeResource::getUrl('edit', ['record' => $programme], panel: 'crs'))
            ->assertOk()
            ->assertSee('Live from Water Wells and read-only here')
            ->assertSee('P-PK-WSH-2026-00012-2')
            ->assertSee('Drilling')
            ->assertSee('$21,600.00')
            // Opens the well in its own module, for someone who has it.
            ->assertSee(WellResource::getUrl('view', ['record' => $well], panel: 'admin'), escape: false);
    }

    public function test_a_programme_without_wells_has_no_wells_section(): void
    {
        $programme = $this->programme('P-YE-FSN-2026-00031', 'Ramadan food parcels');

        $this->actingAs($this->crsUser(['ViewAny:Project', 'View:Project', 'Update:Project']))
            ->get(ProgrammeResource::getUrl('edit', ['record' => $programme], panel: 'crs'))
            ->assertOk()
            ->assertDontSee('Live from Water Wells and read-only here');
    }

    public function test_a_well_shows_its_crs_programme(): void
    {
        $programme = $this->programme('P-PK-WSH-2026-00012');
        $well = $this->well('P-PK-WSH-2026-00012-1');

        // Both modules: the card links back to the programme in the CRS.
        $this->actingAs($this->crsUser(['ViewAny:Project', 'View:Project', 'Update:Project'], UserRole::Administrator))
            ->get(WellResource::getUrl('view', ['record' => $well], panel: 'admin'))
            ->assertOk()
            ->assertSee('Deep water wells, Tharparkar')
            ->assertSee('$48,000.00')
            ->assertSee(ProgrammeResource::getUrl('edit', ['record' => $programme], panel: 'crs'), escape: false);
    }

    public function test_a_wells_only_user_sees_the_programme_but_no_crs_link(): void
    {
        $programme = $this->programme('P-PK-WSH-2026-00012');
        $well = $this->well('P-PK-WSH-2026-00012-1');

        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]))
            ->get(WellResource::getUrl('view', ['record' => $well], panel: 'admin'))
            ->assertOk()
            ->assertSee('Deep water wells, Tharparkar')
            ->assertDontSee('Open in CRS');
    }
}
