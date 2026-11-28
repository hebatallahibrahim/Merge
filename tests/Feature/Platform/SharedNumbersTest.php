<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Crs\Support\ProjectCode;
use App\Domain\Project\Models\Project as Well;
use App\Domain\Project\Support\ProjectIdGenerator;
use App\Platform\ProgrammeNumbers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * One numbering system, as in the CRS: one running number per year shared
 * by CRS programmes and wells (client request, 28 November 2026).
 */
class SharedNumbersTest extends TestCase
{
    use RefreshDatabase;

    private function programme(string $code): void
    {
        DB::table('crs_projects')->insert([
            'project_code' => $code,
            'serial_no' => (string) random_int(1, 999999),
            'sub_code' => 'WSH',
            'title' => 'Programme '.$code,
            'donate_type' => 'Cash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function well(string $code, string $source = 'gift'): Well
    {
        return Well::create([
            'project_id' => $code,
            'status' => 'donation_received',
            'payment_status' => 'ready_for_execution',
            'entry_source' => $source,
        ]);
    }

    public function test_a_new_well_takes_the_next_number_after_the_crs_programmes(): void
    {
        $this->programme('P-IH-HCR-2026-00519');
        $this->well('P-IH-WSH-2026-00439');

        $this->assertSame('P-IH-WSH-2026-00520', app(ProjectIdGenerator::class)->generate(2026));
    }

    public function test_a_new_crs_programme_takes_the_next_number_after_the_wells(): void
    {
        $this->programme('P-KE-EDU-2026-00012');
        $this->well('P-IH-WSH-2026-00040');
        // A well sharing a programme's code still holds that number.
        $this->well('P-IH-WSH-2026-00041-3', 'imported');

        $this->assertSame(42, ProjectCode::nextSequence(2026));
    }

    public function test_each_year_counts_on_its_own(): void
    {
        $this->programme('P-IH-EDU-2025-00594');
        $this->well('P-IH-WSH-2026-00003');

        $this->assertSame(595, ProgrammeNumbers::next(2025));
        $this->assertSame(4, ProgrammeNumbers::next(2026));
        $this->assertSame(1, ProgrammeNumbers::next(2027));
    }

    public function test_a_hand_typed_code_does_not_restart_the_counter(): void
    {
        $this->programme('P-IH-EDU-2026-00010');
        $this->well('P-PK-OLD-2026-X_TMP', 'manual');

        $this->assertSame(11, ProgrammeNumbers::next(2026));
    }

    public function test_wells_whose_number_the_crs_used_are_renumbered(): void
    {
        $this->programme('P-IH-HCR-2026-00437');
        $this->programme('P-IH-EDU-2026-00438');
        $this->programme('P-IH-EDU-2026-00519');
        $clash = $this->well('P-IH-WSH-2026-00437');
        $second = $this->well('P-IH-WSH-2026-00438');
        // Brought over from the CRS: the programme's own code, kept.
        $this->programme('P-IH-WSH-2026-00435');
        $imported = $this->well('P-IH-WSH-2026-00435-1', 'imported');
        // Its number is free in the CRS, so it stays.
        $free = $this->well('P-IH-WSH-2026-00600');

        $this->artisan('wells:renumber-shared')
            ->expectsOutputToContain('P-IH-WSH-2026-00437 is now P-IH-WSH-2026-00601')
            ->expectsOutputToContain('P-IH-WSH-2026-00438 is now P-IH-WSH-2026-00602')
            ->expectsOutputToContain('2 wells renumbered')
            ->assertSuccessful();

        $this->assertSame('P-IH-WSH-2026-00601', $clash->refresh()->project_id);
        $this->assertSame('P-IH-WSH-2026-00602', $second->refresh()->project_id);
        $this->assertSame('P-IH-WSH-2026-00435-1', $imported->refresh()->project_id);
        $this->assertSame('P-IH-WSH-2026-00600', $free->refresh()->project_id);

        // The well's history keeps the old code.
        $this->assertDatabaseHas('project_field_changes', [
            'project_id' => $clash->id,
            'field' => 'project_id',
            'old_value' => 'P-IH-WSH-2026-00437',
            'new_value' => 'P-IH-WSH-2026-00601',
        ]);

        $this->artisan('wells:renumber-shared')
            ->expectsOutputToContain('0 wells renumbered')
            ->assertSuccessful();
    }
}
