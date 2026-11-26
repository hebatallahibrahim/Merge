<?php

declare(strict_types=1);

namespace Tests\Feature\Engineering;

use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Engineering\Support\FieldFormCatalogue;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\EngineeringStagesRelationManager;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Evidence items of type "form" are filled in on screen from "Add
 * deliverable" (26 November 2026: "GPS location · Form" only offered an
 * upload, and the user asked where the form was).
 */
class FormEvidenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Engineering]));
    }

    private function stage(EngineeringStage $stage): ProjectEngineeringStage
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => 'country_assigned',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        $record = $project->engineeringStages()->where('stage', $stage->value)->firstOrFail();
        $record->forceFill(['status' => ProjectEngineeringStage::IN_PROGRESS, 'started_at' => now()])->save();

        return $record;
    }

    public function test_every_form_item_has_an_on_screen_form_at_its_own_stage(): void
    {
        $items = StageDeliverableDefinition::where('type', 'form')->get();

        $this->assertNotEmpty($items);

        foreach ($items as $item) {
            $form = FieldFormCatalogue::find($item->form_code);

            $this->assertNotNull($form, "{$item->name} has no on-screen form");
            $this->assertSame($item->stage, $form['stage'] ?? $item->stage, "{$item->name} is filled in at another stage");
        }
    }

    public function test_the_gps_location_is_filled_in_from_add_deliverable_and_counts(): void
    {
        $stage = $this->stage(EngineeringStage::ProjectDesign);
        $gps = StageDeliverableDefinition::where('name', 'GPS location')->sole();

        $this->assertContains('GPS location (0 of 1)', $stage->missingDeliverables());

        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $stage->project, 'pageClass' => ViewProject::class])
            ->mountAction(TestAction::make('addDeliverable')->table($stage))
            ->fillForm(['definition_id' => $gps->id])
            ->assertActionDataSet(['source' => 'form'])
            ->fillForm(['form' => ['latitude' => 24.8607, 'longitude' => 67.0011, 'method' => 'Phone GPS', 'landmark' => 'Village well square']])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $record = FieldFormRecord::where('form_code', 'P01')->sole();
        $this->assertSame(FieldFormRecord::SUBMITTED, $record->status);
        $this->assertEquals(24.8607, $record->data['latitude']);
        $this->assertNotContains('GPS location (0 of 1)', $stage->refresh()->missingDeliverables());
    }

    public function test_an_empty_form_is_refused(): void
    {
        $stage = $this->stage(EngineeringStage::ProjectDesign);
        $gps = StageDeliverableDefinition::where('name', 'GPS location')->sole();

        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $stage->project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('addDeliverable')->table($stage), data: ['definition_id' => $gps->id, 'source' => 'form', 'form' => []]);

        $this->assertSame(0, FieldFormRecord::count());
        $this->assertContains('GPS location (0 of 1)', $stage->refresh()->missingDeliverables());
    }

    public function test_the_paper_sheet_can_still_be_linked_instead(): void
    {
        $stage = $this->stage(EngineeringStage::ProjectDesign);
        $gps = StageDeliverableDefinition::where('name', 'GPS location')->sole();

        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $stage->project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('addDeliverable')->table($stage), data: [
                'definition_id' => $gps->id, 'source' => 'link', 'links' => 'https://drive.example.test/gps-sheet',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(0, FieldFormRecord::count());
        $this->assertNotContains('GPS location (0 of 1)', $stage->refresh()->missingDeliverables());
    }
}
