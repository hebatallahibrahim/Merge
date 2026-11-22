<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Donation\Models\Donation;
use App\Domain\Project\Actions\AssignCountry;
use App\Domain\Project\Actions\CreateProjectsFromDonation;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Support\ProjectIdGenerator;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Project codes follow the CRS: P-{OFFICE}-{PROGRAM}-{YEAR}-{5 digits},
 * one running number per year.
 */
class ProjectCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class]);
    }

    private function project(string $id, array $attributes = []): Project
    {
        return Project::create([
            'project_id' => $id,
            'status' => 'donation_received',
            'payment_status' => 'not_funded',
            'amount_received' => 0,
            'entry_source' => 'gift',
            ...$attributes,
        ]);
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_10_26_000100_restore_crs_codes_on_imported_projects.php');
    }

    public function test_the_first_code_of_a_year(): void
    {
        $this->assertSame('P-IH-WSH-2026-00001', app(ProjectIdGenerator::class)->generate(2026));
    }

    public function test_the_sequence_runs_on_from_every_code_in_the_year(): void
    {
        // Office and programme do not matter: one counter per year, as in the CRS.
        $this->project('P-PK-WSH-2026-00436-2');
        $this->project('P-IH-WSH-2026-00120');
        $this->project('P-IH-WSH-2025-00900');
        $this->project('PAK-CW-2026-9999');

        $this->assertSame('P-IH-WSH-2026-00437', app(ProjectIdGenerator::class)->generate(2026));
    }

    public function test_a_gift_opens_projects_with_crs_codes_that_survive_country_assignment(): void
    {
        $donation = Donation::create([
            'reference' => 'DON-2026-00001',
            'quantity' => 2,
            'amount' => 3000,
            'currency' => 'USD',
            'received_at' => now(),
        ]);

        $projects = app(CreateProjectsFromDonation::class)->handle($donation);
        $year = now()->year;

        $this->assertSame(["P-IH-WSH-{$year}-00001", "P-IH-WSH-{$year}-00002"], $projects->pluck('project_id')->all());

        app(AssignCountry::class)->handle($projects->first(), Country::where('iso_code', 'PK')->firstOrFail());

        $this->assertSame("P-IH-WSH-{$year}-00001", $projects->first()->refresh()->project_id);
    }

    public function test_an_old_pen_placeholder_is_replaced_when_the_country_is_assigned(): void
    {
        $project = $this->project('PEN-SW-2026-0003');

        app(AssignCountry::class)->handle($project, Country::where('iso_code', 'PK')->firstOrFail());

        $this->assertTrue(ProjectIdGenerator::isCrsCode($project->refresh()->project_id));
    }

    public function test_imported_wells_take_back_their_crs_codes_and_can_be_rolled_back(): void
    {
        $single = $this->project('PAK-CW-2026-0262', [
            'entry_source' => 'imported',
            'entry_note' => 'Imported from CRS. CRS program code: P-PK-WSH-2026-00021. CRS status: completed.',
        ]);
        $second = $this->project('GHA-CW-2024-0002', [
            'entry_source' => 'imported',
            'entry_note' => 'Imported from CRS. CRS program code: P-IH-WSH-2024-00546. CRS status: completed. Well 2 of 3. Programme: Wells for Kara.',
        ]);
        $odd = $this->project('PAK-CW-2024-0100', [
            'entry_source' => 'imported',
            'entry_note' => 'Imported from CRS. CRS program code: PROJ287. CRS status: archived.',
        ]);
        $gift = $this->project('BEN-SW-2026-0002');

        $this->migration()->up();

        $this->assertSame('P-PK-WSH-2026-00021', $single->refresh()->project_id);
        $this->assertSame('P-IH-WSH-2024-00546-2', $second->refresh()->project_id);
        $this->assertStringEndsWith('Earlier WMS ID: PAK-CW-2026-0262.', $single->entry_note);
        $this->assertSame('PAK-CW-2024-0100', $odd->refresh()->project_id);
        $this->assertSame('BEN-SW-2026-0002', $gift->refresh()->project_id);

        // Running it again changes nothing.
        $this->migration()->up();
        $this->assertSame(1, substr_count($single->refresh()->entry_note, 'Earlier WMS ID'));

        $this->migration()->down();

        $this->assertSame('PAK-CW-2026-0262', $single->refresh()->project_id);
        $this->assertSame('GHA-CW-2024-0002', $second->refresh()->project_id);
        $this->assertStringNotContainsString('Earlier WMS ID', $single->entry_note);
        $this->assertStringEndsWith('CRS status: completed.', $single->entry_note);
    }
}
