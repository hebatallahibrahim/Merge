<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Actions\ImportCrsWellProjects;
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportCrsWellProjectsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class]);
    }

    /** A row as the CRS "Export Data" action writes it. */
    private function crsRow(array $overrides = []): array
    {
        return array_merge([
            'Program Code' => 'WASH-2025-001',
            'Program Name' => 'Wells for Kara',
            'Start Date' => '15/03/2025',
            'End Date' => '20/09/2025',
            'Country' => 'Ghana',
            'Cities' => 'Tamale',
            'Partner' => 'Kara Water Trust',
            'Status' => 'Completed',
            'Reason' => '-',
            'Donor Name' => 'Ahmed Family',
            'Donor Cost' => '$3,000.00',
            'Award Amount' => '$3,000.00',
            'Main Category' => 'WASH (Water Access, Sanitation & Hygiene)',
            'Sub Category' => 'Water Access Program',
            'Child Category' => 'Well',
            'Wells' => '3',
            'Documents Link' => 'https://drive.example.com/wash-001',
            'Media Link' => '-',
            'Notes' => '-',
        ], $overrides);
    }

    private function import(array $rows, bool $dryRun = false): array
    {
        return app(ImportCrsWellProjects::class)->handle($rows, $dryRun);
    }

    public function test_a_programme_with_several_wells_becomes_one_project_per_well(): void
    {
        $result = $this->import([$this->crsRow(['Award Amount' => '$1,000.00', 'Donor Cost' => '$1,000.00'])]);

        $this->assertSame([], $result['errors']);
        $this->assertSame(3, $result['imported']);
        $this->assertSame(1, $result['programmes']);

        $projects = Project::orderBy('project_id')->get();

        // WASH-2025-001 is not a CRS-format code, so the wells take new ones.
        $this->assertSame(
            ['P-IH-WSH-2025-00001', 'P-IH-WSH-2025-00002', 'P-IH-WSH-2025-00003'],
            $projects->pluck('project_id')->all(),
        );

        // 1000 / 3: the remainder lands on the last well so the total holds.
        $this->assertSame(['333.33', '333.33', '333.34'], $projects->pluck('contracted_amount')->map(fn ($v) => (string) $v)->all());
        $this->assertEqualsWithDelta(1000.0, $projects->sum('contracted_amount'), 0.001);

        $first = $projects->first();
        $this->assertSame('imported', $first->entry_source);
        $this->assertSame('Custom Well', $first->wellType->name);
        $this->assertSame('Ghana', $first->country->name);
        $this->assertSame('Tamale', $first->village);
        $this->assertSame('closed', $first->status->getValue());
        $this->assertSame(PaymentStatus::FullyFunded, $first->payment_status);
        $this->assertSame('2025-09-20', $first->closed_at->toDateString());
        $this->assertSame('Ahmed Family', $first->historical_donor_name);
        $this->assertStringContainsString('CRS program code: WASH-2025-001.', $first->entry_note);
        $this->assertStringContainsString('Well 1 of 3.', $first->entry_note);
    }

    public function test_a_well_keeps_its_crs_code(): void
    {
        $this->import([
            $this->crsRow(['Program Code' => 'P-PK-WSH-2026-00021', 'Country' => 'PK', 'Wells' => '1']),
            $this->crsRow(['Program Code' => 'P-IH-WSH-2024-00546', 'Wells' => '2']),
        ]);

        $this->assertSame(
            ['P-IH-WSH-2024-00546-1', 'P-IH-WSH-2024-00546-2', 'P-PK-WSH-2026-00021'],
            Project::orderBy('project_id')->pluck('project_id')->all(),
        );
    }

    public function test_unknown_partners_are_created_and_linked_to_the_country(): void
    {
        $result = $this->import([$this->crsRow()]);

        $this->assertSame(['Kara Water Trust'], $result['partners_created']);

        $partner = Implementer::where('name', 'Kara Water Trust')->firstOrFail();
        $this->assertTrue($partner->countries()->where('name', 'Ghana')->exists());
        $this->assertSame(3, Project::where('implementer_id', $partner->id)->count());
    }

    public function test_crs_links_become_project_documents(): void
    {
        $this->import([$this->crsRow(['Wells' => '1'])]);

        $document = ProjectDocument::sole();
        $this->assertSame('https://drive.example.com/wash-001', $document->url);
        $this->assertSame(ProjectDocument::SOURCE_LINK, $document->source);
    }

    public function test_statuses_are_mapped_to_wms_stages(): void
    {
        $this->import([
            $this->crsRow(['Program Code' => 'A', 'Status' => 'Ongoing', 'Wells' => '1', 'Donor Cost' => '-', 'Award Amount' => '-']),
            $this->crsRow(['Program Code' => 'B', 'Status' => 'Planned', 'Wells' => '1', 'Donor Cost' => '-', 'Award Amount' => '-']),
            $this->crsRow(['Program Code' => 'C', 'Status' => 'Hold & Blocked', 'Wells' => '1', 'Reason' => 'Access road flooded']),
            $this->crsRow(['Program Code' => 'D', 'Status' => 'Archived', 'Wells' => '1']),
        ]);

        $byCode = fn (string $code) => Project::where('entry_note', 'like', "%code: {$code}.%")->sole();

        $this->assertSame('drilling', $byCode('A')->status->getValue());
        $this->assertSame(PaymentStatus::ReadyForExecution, $byCode('A')->payment_status);
        $this->assertSame('donation_received', $byCode('B')->status->getValue());
        $this->assertSame(PaymentStatus::NotFunded, $byCode('B')->payment_status);
        $this->assertSame('donation_received', $byCode('C')->status->getValue());
        $this->assertStringContainsString('Reason: Access road flooded.', $byCode('C')->entry_note);
        $this->assertSame('closed', $byCode('D')->status->getValue());
    }

    public function test_a_zero_donor_cost_counts_as_unknown(): void
    {
        $this->import([$this->crsRow(['Wells' => '1', 'Donor Cost' => '$0.00', 'Award Amount' => '$500.00'])]);

        // Closed and paid in full, so received falls back to the award.
        $this->assertEquals(500, Project::sole()->amount_received);
    }

    public function test_programmes_that_are_not_wells_are_skipped(): void
    {
        $result = $this->import([
            $this->crsRow(['Program Code' => 'TANK-1', 'Child Category' => 'Tank']),
            $this->crsRow(['Program Code' => 'WELL-1', 'Wells' => '1']),
        ]);

        $this->assertSame(1, $result['imported']);
        $this->assertCount(1, $result['skipped']);
        $this->assertStringContainsString('TANK-1', $result['skipped'][0]);
    }

    public function test_a_dry_run_saves_nothing(): void
    {
        $result = $this->import([$this->crsRow()], dryRun: true);

        $this->assertSame(3, $result['imported']);
        $this->assertSame(0, Project::count());
        $this->assertFalse(Implementer::where('name', 'Kara Water Trust')->exists());
    }

    public function test_running_twice_does_not_duplicate(): void
    {
        $this->import([$this->crsRow()]);
        $second = $this->import([$this->crsRow()]);

        $this->assertSame(0, $second['imported']);
        $this->assertCount(1, $second['skipped']);
        $this->assertSame(3, Project::count());
    }

    public function test_one_bad_row_stops_the_whole_import(): void
    {
        $result = $this->import([
            $this->crsRow(['Program Code' => 'GOOD']),
            $this->crsRow(['Program Code' => 'BAD', 'Country' => 'Atlantis']),
        ]);

        $this->assertSame(0, $result['imported']);
        $this->assertSame(['Row 3 (BAD): country not recognised: Atlantis'], $result['errors']);
        $this->assertSame(0, Project::count());
        $this->assertFalse(Implementer::where('name', 'Kara Water Trust')->exists());
    }

    public function test_country_aliases_and_fractional_wells(): void
    {
        $ok = $this->import([$this->crsRow(['Country' => 'Gambia', 'Wells' => '1'])]);
        $this->assertSame([], $ok['errors']);
        $this->assertSame('The Gambia', Project::sole()->country->name);

        $bad = $this->import([$this->crsRow(['Program Code' => 'X', 'Wells' => '2.5'])]);
        $this->assertStringContainsString('Wells must be a whole number', $bad['errors'][0]);
    }

    public function test_the_command_reads_a_crs_workbook(): void
    {
        $row = $this->crsRow();
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([array_keys($row), array_values($row)]);
        $path = tempnam(sys_get_temp_dir(), 'crs').'.xlsx';
        (new Xlsx($book))->save($path);

        $this->artisan('wms:import-crs-wells', ['file' => $path])
            ->expectsOutputToContain('Ready to import 3 projects from 1 CRS programmes')
            ->assertSuccessful();
        $this->assertSame(0, Project::count());

        $this->artisan('wms:import-crs-wells', ['file' => $path, '--commit' => true])
            ->expectsOutputToContain('Imported 3 projects')
            ->assertSuccessful();
        $this->assertSame(3, Project::count());

        @unlink($path);
    }
}
