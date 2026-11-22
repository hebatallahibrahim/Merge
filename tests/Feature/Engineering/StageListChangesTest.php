<?php

declare(strict_types=1);

namespace Tests\Feature\Engineering;

use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The client's changes to the stage list (5 November 2026): project
 * design first, test results as documents, the contract at construction,
 * a photograph at every stage but technical acceptance and handover, and
 * the handover document alone. Checked on a fresh install and on data
 * that was already there.
 */
class StageListChangesTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_11_05_000100_add_project_design_stage_and_rework_deliverables.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);
    }

    private function project(string $status = 'donation_received'): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'status' => $status,
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    /** @return array<int, string> */
    private function items(EngineeringStage $stage, ?string $type = null): array
    {
        return StageDeliverableDefinition::whereNull('engineering_template_stage_id')
            ->where('stage', $stage->value)
            ->when($type, fn ($q) => $q->where('type', $type))
            ->pluck('name')
            ->all();
    }

    public function test_project_design_is_the_first_stage_of_a_new_project(): void
    {
        $first = $this->project()->engineeringStages()->first();

        $this->assertSame(EngineeringStage::ProjectDesign, $first->stage);
        $this->assertSame(1, $first->sequence);
        $this->assertSame('required', $first->requirement);
        $this->assertSame(
            ['Project design', 'GPS location', 'Beneficiaries', 'Project design photographs'],
            $this->items(EngineeringStage::ProjectDesign),
        );
    }

    public function test_the_deliverable_list_matches_what_the_client_asked_for(): void
    {
        $this->assertSame(0, StageDeliverableDefinition::where('type', 'test_result')->count());
        $this->assertArrayNotHasKey('test_result', StageDeliverableDefinition::TYPES);

        $this->assertSame(['Site assessment and beneficiaries'], $this->items(EngineeringStage::FieldAssessment, 'form'));
        $this->assertSame(['Pumping test results', 'Yield and water level record'], $this->items(EngineeringStage::DevelopmentAndPumpingTest, 'document'));
        $this->assertContains('Contract', $this->items(EngineeringStage::ConstructionAndInstallation, 'document'));
        $this->assertSame(['Handover certificate'], $this->items(EngineeringStage::Handover));

        foreach (EngineeringStage::cases() as $stage) {
            $photos = $this->items($stage, 'photo');

            in_array($stage, [EngineeringStage::TechnicalAcceptance, EngineeringStage::Handover], true)
                ? $this->assertSame([], $photos, $stage->label())
                : $this->assertNotEmpty($photos, $stage->label().' has no photograph item.');
        }
    }

    public function test_existing_data_is_brought_into_line(): void
    {
        $open = $this->project('drilling');
        $closed = $this->project('closed');
        $this->putBackTheOldList();

        $assessment = $this->stageId($open, 'field_assessment');
        $beneficiaries = DB::table('stage_deliverable_definitions')->where('name', 'Beneficiary count and intended use')->value('id');
        DB::table('stage_deliverable_submissions')->insert([
            'project_engineering_stage_id' => $assessment, 'definition_id' => $beneficiaries,
            'file_url' => 'https://drive.example.com/beneficiaries', 'created_at' => now(), 'updated_at' => now(),
        ]);

        (require base_path(self::MIGRATION))->up();

        // The new stage comes first, and every other moves down one.
        $this->assertSame(1, DB::table('project_engineering_stages')->where('id', $this->stageId($open, 'project_design'))->value('sequence'));
        $this->assertSame(2, DB::table('project_engineering_stages')->where('id', $assessment)->value('sequence'));
        $this->assertSame(17, $open->engineeringStages()->count());
        $this->assertSame('pending', $open->engineeringStages()->first()->status);
        $this->assertSame('not_applicable', $closed->engineeringStages()->first()->status);

        // Evidence handed in for the merged item still counts, on the form.
        $form = DB::table('stage_deliverable_definitions')->where('name', 'Site assessment and beneficiaries')->first();
        $this->assertSame('form', $form->type);
        $this->assertSame($form->id, DB::table('stage_deliverable_submissions')->value('definition_id'));
        $this->assertFalse(DB::table('stage_deliverable_definitions')->where('id', $beneficiaries)->exists());

        $this->assertSame(0, DB::table('stage_deliverable_definitions')->where('type', 'test_result')->count());
        $this->assertSame(['Handover certificate'], $this->items(EngineeringStage::Handover));
        $this->assertContains('Contract', $this->items(EngineeringStage::ConstructionAndInstallation));
        $this->assertContains('Permit photographs', $this->items(EngineeringStage::PermitsAndApprovals));

        // New items are for new projects only: a well under way gets them
        // as optional, and its project design stage too.
        $this->assertSame('optional', $open->engineeringStages()->first()->requirement);
        $permits = $open->engineeringStages()->where('stage', 'permits_and_approvals')->first();
        $this->assertFalse($permits->applicableDefinitions()->firstWhere('name', 'Permit photographs')->is_required);
        $this->assertNotContains('Permit photographs', array_map(fn ($m) => explode(' (', $m)[0], $permits->missingDeliverables()));

        $new = $this->project('contracted');
        $this->assertSame('required', $new->engineeringStages()->first()->requirement);
        $newPermits = $new->engineeringStages()->where('stage', 'permits_and_approvals')->first();
        $this->assertTrue($newPermits->applicableDefinitions()->firstWhere('name', 'Permit photographs')->is_required);

        // Run twice, nothing doubles.
        (require base_path(self::MIGRATION))->up();
        $this->assertSame(17, $open->engineeringStages()->count());
        $this->assertCount(1, $this->items(EngineeringStage::PermitsAndApprovals, 'photo'));
    }

    private function stageId(Project $project, string $stage): ?int
    {
        return DB::table('project_engineering_stages')->where('project_id', $project->id)->where('stage', $stage)->value('id');
    }

    /** The data as it stood before 5 November 2026. */
    private function putBackTheOldList(): void
    {
        DB::table('project_engineering_stages')->where('stage', 'project_design')->delete();
        DB::table('project_engineering_stages')->decrement('sequence');
        DB::table('well_type_stages')->where('stage', 'project_design')->delete();

        DB::table('stage_deliverable_definitions')->where('is_provisional', false)->delete();

        $old = [
            ['field_assessment', 'Site assessment report', 'document'],
            ['field_assessment', 'Beneficiary count and intended use', 'form'],
            ['development_and_pumping_test', 'Pumping test results', 'test_result'],
            ['development_and_pumping_test', 'Yield and water level record', 'form'],
            ['water_quality_testing', 'Water quality analysis certificate', 'test_result'],
            ['testing_and_commissioning', 'Performance verification', 'test_result'],
            ['handover', 'Receiving entity details', 'form'],
        ];

        foreach ($old as [$stage, $name, $type]) {
            DB::table('stage_deliverable_definitions')->insert([
                'stage' => $stage, 'name' => $name, 'type' => $type, 'minimum_count' => 1,
                'is_required' => true, 'is_provisional' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
