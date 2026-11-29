<?php

declare(strict_types=1);

namespace Tests\Feature\Engineering;

use App\Domain\Engineering\Actions\ChooseEngineeringStages;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Actions\SaveStagesAsTemplate;
use App\Domain\Engineering\Actions\SetStageRequirements;
use App\Domain\Engineering\Actions\SubmitStageDeliverable;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\EngineeringTemplate;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\EngineeringTemplates\Pages\CreateEngineeringTemplate;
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
 * A well goes through the stages its template sets: all sixteen for a
 * large well, four for a small one, adjustable per project while the
 * stages are untouched. Each stage lists what it asks for in place.
 */
class EngineeringTemplatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));
    }

    private function small(): EngineeringTemplate
    {
        return EngineeringTemplate::where('name', 'Small well (5 stages)')->firstOrFail();
    }

    private function full(): EngineeringTemplate
    {
        return EngineeringTemplate::where('name', 'Full well (all 17 stages)')->firstOrFail();
    }

    private function project(string $slug = 'solar-well'): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', $slug)->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => 'country_assigned',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    /** @return array<int, string> */
    private function applying(Project $project): array
    {
        return $project->engineeringStages()->where('requirement', '!=', 'not_applicable')
            ->pluck('stage')->map(fn (EngineeringStage $s) => $s->value)->all();
    }

    private function stage(Project $project, EngineeringStage $stage): ProjectEngineeringStage
    {
        return $project->engineeringStages()->where('stage', $stage->value)->firstOrFail();
    }

    public function test_a_new_project_starts_from_its_well_types_template(): void
    {
        WellType::where('slug', 'shallow-hand-pump')->update(['engineering_template_id' => $this->small()->id]);

        $project = $this->project('shallow-hand-pump');

        $this->assertSame($this->small()->id, $project->engineering_template_id);
        $this->assertEqualsCanonicalizing(
            ['project_design', 'field_assessment', 'drilling_and_completion', 'water_quality_testing', 'handover'],
            $this->applying($project),
        );
        $this->assertSame(ProjectEngineeringStage::NOT_APPLICABLE, $this->stage($project, EngineeringStage::FeasibilityDecision)->status);
    }

    public function test_a_type_without_a_template_keeps_the_old_matrix(): void
    {
        $project = $this->project('shallow-hand-pump');

        $this->assertNull($project->engineering_template_id);
        $this->assertSame('optional', $this->stage($project, EngineeringStage::HydrogeologicalSurvey)->requirement);
    }

    public function test_switching_template_leaves_stages_with_work_alone(): void
    {
        $project = $this->project();
        $this->stage($project, EngineeringStage::PermitsAndApprovals)->update(['status' => ProjectEngineeringStage::IN_PROGRESS]);

        $kept = app(ChooseEngineeringStages::class)->handle(
            $project,
            $this->small(),
            ChooseEngineeringStages::stagesIn($this->small()),
        );

        $this->assertSame(['6. Permits & Regulatory Approvals'], $kept);
        $this->assertSame($this->small()->id, $project->refresh()->engineering_template_id);
        $this->assertSame(ProjectEngineeringStage::IN_PROGRESS, $this->stage($project, EngineeringStage::PermitsAndApprovals)->status);
        $this->assertSame(ProjectEngineeringStage::NOT_APPLICABLE, $this->stage($project, EngineeringStage::FeasibilityDecision)->status);
        $this->assertCount(6, $this->applying($project), 'The five template stages plus the one already under way.');

        // And back: a stage ticked on again is pending, ready to start.
        app(ChooseEngineeringStages::class)->handle($project, $this->full(), ChooseEngineeringStages::stagesIn($this->full()));
        $this->assertSame(ProjectEngineeringStage::PENDING, $this->stage($project, EngineeringStage::FeasibilityDecision)->status);
    }

    public function test_a_closed_project_cannot_change_its_stages(): void
    {
        $project = $this->project();
        $project->forceFill(['status' => 'closed'])->save();

        $this->expectExceptionMessage('closed or cancelled');

        app(ChooseEngineeringStages::class)->handle($project->refresh(), $this->small(), []);
    }

    public function test_a_templates_own_items_replace_the_general_list(): void
    {
        $project = $this->project();
        $general = $this->stage($project, EngineeringStage::FieldAssessment)->applicableDefinitions()->pluck('name');
        $this->assertContains('Site photographs', $general);

        $templateStage = $this->small()->stages()->where('stage', 'field_assessment')->firstOrFail();
        $templateStage->deliverables()->create(['name' => 'One site photo', 'type' => 'photo', 'minimum_count' => 1, 'is_required' => true]);

        app(ChooseEngineeringStages::class)->handle($project, $this->small(), ChooseEngineeringStages::stagesIn($this->small()));

        $stage = $this->stage($project->refresh(), EngineeringStage::FieldAssessment);
        $this->assertSame(['One site photo'], $stage->applicableDefinitions()->pluck('name')->all());
        $this->assertSame([['name' => 'One site photo', 'type' => 'Photo', 'required' => true, 'have' => 0, 'need' => 1]], $stage->checklist());
    }

    public function test_a_stage_with_evidence_keeps_its_list_when_the_template_changes(): void
    {
        $project = $this->project();
        $stage = $this->stage($project, EngineeringStage::FieldAssessment);
        $photos = $stage->applicableDefinitions()->firstWhere('name', 'Site photographs');
        app(SubmitStageDeliverable::class)->handle($stage, $photos, links: ['https://drive.example/a', 'https://drive.example/b']);

        $this->small()->stages()->where('stage', 'field_assessment')->firstOrFail()
            ->deliverables()->create(['name' => 'One site photo', 'type' => 'photo', 'minimum_count' => 1, 'is_required' => true]);

        app(ChooseEngineeringStages::class)->handle($project, $this->small(), ChooseEngineeringStages::stagesIn($this->small()));

        $names = $this->stage($project->refresh(), EngineeringStage::FieldAssessment)->applicableDefinitions()->pluck('name');
        $this->assertContains('Site photographs', $names, 'The evidence already handed in no longer counts toward anything.');
        $this->assertNotContains('One site photo', $names);
    }

    public function test_a_gate_waived_by_hand_survives_choose_stages(): void
    {
        $project = $this->project();
        $this->stage($project, EngineeringStage::FeasibilityDecision)->update([
            'status' => ProjectEngineeringStage::NOT_APPLICABLE,
            'note' => 'Existing borehole, no new study needed',
            'completed_at' => now(),
        ]);

        $kept = app(ChooseEngineeringStages::class)->handle($project, $this->full(), ChooseEngineeringStages::stagesIn($this->full()));

        $gate = $this->stage($project, EngineeringStage::FeasibilityDecision);
        $this->assertSame(ProjectEngineeringStage::NOT_APPLICABLE, $gate->status);
        $this->assertSame('Existing borehole, no new study needed', $gate->note);
        $this->assertSame(['5. Technical Feasibility Decision'], $kept);
    }

    public function test_evidence_and_templates_in_use_cannot_be_deleted(): void
    {
        $project = $this->project();
        $stage = $this->stage($project, EngineeringStage::FieldAssessment);
        $photos = $stage->applicableDefinitions()->firstWhere('name', 'Site photographs');
        app(SubmitStageDeliverable::class)->handle($stage, $photos, links: ['https://drive.example/a']);

        $photos->delete();
        $this->assertNotNull(StageDeliverableDefinition::find($photos->id), 'An item with evidence was deleted.');

        app(ChooseEngineeringStages::class)->handle($project, $this->small(), ChooseEngineeringStages::stagesIn($this->small()));
        $this->assertFalse(auth()->user()->can('delete', $this->small()), 'A template a project follows could be deleted.');
        $this->assertTrue(auth()->user()->can('delete', EngineeringTemplate::create(['name' => 'Spare'])));
    }

    public function test_operations_cannot_change_a_templates_items(): void
    {
        $item = $this->small()->stages()->where('stage', 'handover')->firstOrFail()
            ->deliverables()->create(['name' => 'Handover photo', 'type' => 'photo', 'minimum_count' => 1, 'is_required' => true]);
        $general = StageDeliverableDefinition::whereNull('engineering_template_stage_id')->firstOrFail();
        $operations = User::factory()->create(['role' => UserRole::Operations]);

        $this->assertFalse($operations->can('update', $item));
        $this->assertTrue($operations->can('update', $general));
    }

    public function test_a_text_item_is_answered_in_words(): void
    {
        $project = $this->project();
        $stage = $this->stage($project, EngineeringStage::FieldAssessment);
        $item = StageDeliverableDefinition::create([
            'stage' => 'field_assessment', 'name' => 'Community contact', 'type' => 'text', 'minimum_count' => 1, 'is_required' => true,
        ]);

        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callTableAction('addDeliverable', $stage, data: ['definition_id' => $item->id, 'text' => 'Imam Yusuf, 0300 1234567'])
            ->assertHasNoTableActionErrors();

        $submission = $stage->submissions()->where('definition_id', $item->id)->sole();
        $this->assertSame('Imam Yusuf, 0300 1234567', $submission->metadata['text']);
        $this->assertSame(0, $project->documents()->where('title', 'Community contact')->count(), 'A written answer has nothing to file.');

        $this->expectExceptionMessage('Write the answer');
        app(SubmitStageDeliverable::class)->handle($stage, $item, text: '   ');
    }

    public function test_the_engineering_tab_lists_what_each_stage_asks_for(): void
    {
        $project = $this->project();

        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertSee('Site photographs')
            ->assertSee('0/4');
    }

    public function test_choose_stages_is_for_engineering_and_applies_the_ticks(): void
    {
        $project = $this->project();

        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertActionHidden(TestAction::make('chooseStages')->table());

        $this->actingAs(User::factory()->create(['role' => UserRole::Engineering]));
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('chooseStages')->table(), data: [
                'template_id' => $this->small()->id,
                'stages' => ['field_assessment', 'drilling_and_completion', 'water_quality_testing', 'handover', 'permits_and_approvals'],
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Stages updated');

        $this->assertCount(5, $this->applying($project));
        $this->assertSame('required', $this->stage($project, EngineeringStage::PermitsAndApprovals)->requirement);
    }

    public function test_custom_stages_apply_without_a_template(): void
    {
        $project = $this->project();

        $this->actingAs(User::factory()->create(['role' => UserRole::Engineering]));
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('chooseStages')->table(), data: [
                'template_id' => 'custom',
                'stages' => ['field_assessment', 'handover'],
            ])
            ->assertHasNoActionErrors();

        $this->assertNull($project->refresh()->engineering_template_id);
        $this->assertEqualsCanonicalizing(['field_assessment', 'handover'], $this->applying($project));
    }

    public function test_custom_stages_save_when_a_greyed_out_stage_is_ticked(): void
    {
        // The case the client hit: a stage with work is greyed out but
        // still ticked, and the form refused it as "invalid".
        $project = $this->project();
        $this->stage($project, EngineeringStage::FieldAssessment)->update(['status' => ProjectEngineeringStage::APPROVED, 'approved_at' => now()]);

        $this->actingAs(User::factory()->create(['role' => UserRole::Engineering]));
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('chooseStages')->table(), data: [
                'template_id' => 'custom',
                'stages' => ['field_assessment', 'handover'],
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Stages updated');

        $this->assertEqualsCanonicalizing(['field_assessment', 'handover'], $this->applying($project));
    }

    public function test_the_tab_shows_only_the_chosen_stages_and_marks_optional_ones(): void
    {
        $project = $this->project();

        $this->actingAs(User::factory()->create(['role' => UserRole::Engineering]));
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('chooseStages')->table(), data: [
                'template_id' => $this->small()->id,
                'stages' => ChooseEngineeringStages::stagesIn($this->small()),
                'optional' => ['water_quality_testing'],
            ])
            ->assertHasNoActionErrors();

        $this->assertSame('optional', $this->stage($project, EngineeringStage::WaterQualityTesting)->requirement);
        $this->assertSame('required', $this->stage($project, EngineeringStage::Handover)->requirement);

        $shown = $project->engineeringStages()->whereIn('stage', ['field_assessment', 'drilling_and_completion', 'water_quality_testing', 'handover'])->get();
        $hidden = $this->stage($project, EngineeringStage::FeasibilityDecision);

        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project->refresh(), 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords($shown)
            ->assertCanNotSeeTableRecords([$hidden])
            ->assertSee('5 of 17 stages');
    }

    public function test_custom_stages_can_be_saved_as_a_named_template_and_used_again(): void
    {
        $first = $this->project();

        $this->actingAs(User::factory()->create(['role' => UserRole::Engineering]));
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $first, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('chooseStages')->table(), data: [
                'template_id' => 'custom',
                'stages' => ['field_assessment', 'drilling_and_completion', 'development_and_pumping_test', 'handover'],
                'optional' => ['development_and_pumping_test'],
                'save_template' => true,
                'template_name' => 'Medium well (4 stages)',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Stages updated and saved as "Medium well (4 stages)"');

        $saved = EngineeringTemplate::where('name', 'Medium well (4 stages)')->firstOrFail();
        $this->assertTrue($saved->is_active);
        $this->assertSame($saved->id, $first->refresh()->engineering_template_id);
        $this->assertSame('optional', $saved->requirementFor(EngineeringStage::DevelopmentAndPumpingTest));
        $this->assertSame('not_applicable', $saved->requirementFor(EngineeringStage::FeasibilityDecision));

        // The next well picks it like any other template.
        $second = $this->project();
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $second, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('chooseStages')->table(), data: [
                'template_id' => $saved->id,
                'stages' => ChooseEngineeringStages::stagesIn($saved),
                'optional' => ['development_and_pumping_test'],
            ])
            ->assertHasNoActionErrors();

        $this->assertEqualsCanonicalizing(['field_assessment', 'drilling_and_completion', 'development_and_pumping_test', 'handover'], $this->applying($second));
        $this->assertSame('optional', $this->stage($second, EngineeringStage::DevelopmentAndPumpingTest)->requirement);

        // A name already taken is refused, and nothing is changed.
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $second, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('chooseStages')->table(), data: [
                'template_id' => 'custom',
                'stages' => ['handover'],
                'save_template' => true,
                'template_name' => 'Small well (5 stages)',
            ])
            ->assertHasActionErrors(['template_name' => 'unique']);
        $this->assertCount(4, $this->applying($second));
    }

    public function test_a_template_can_be_renamed_and_its_stages_changed(): void
    {
        $project = $this->project();
        app(ChooseEngineeringStages::class)->handle($project, $this->small(), ChooseEngineeringStages::stagesIn($this->small()));

        $this->actingAs(User::factory()->create(['role' => UserRole::Engineering]));
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project->refresh(), 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('editTemplate')->table(), data: [
                'template_id' => $this->small()->id,
                'name' => 'Small well (3 stages)',
                'stages' => ['field_assessment', 'drilling_and_completion', 'handover'],
                'optional' => ['handover'],
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Template "Small well (3 stages)" saved');

        $template = EngineeringTemplate::where('name', 'Small well (3 stages)')->firstOrFail();
        $this->assertSame('not_applicable', $template->requirementFor(EngineeringStage::WaterQualityTesting));
        $this->assertSame('optional', $template->requirementFor(EngineeringStage::Handover));

        // The well already on it keeps its five stages.
        $this->assertCount(5, $this->applying($project));

        // Another template's name is refused.
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('editTemplate')->table(), data: [
                'template_id' => $template->id,
                'name' => 'Full well (all 17 stages)',
                'stages' => ['handover'],
            ])
            ->assertHasActionErrors(['name' => 'unique']);
    }

    public function test_an_unused_template_is_deleted_and_one_in_use_is_hidden(): void
    {
        $unused = app(SaveStagesAsTemplate::class)->handle('Spare template', ['handover']);
        $used = app(SaveStagesAsTemplate::class)->handle('Medium well', ['field_assessment', 'handover']);
        WellType::where('slug', 'solar-well')->update(['engineering_template_id' => $used->id]);
        $project = $this->project();

        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertActionHidden(TestAction::make('deleteTemplate')->table());

        $this->actingAs(User::factory()->create(['role' => UserRole::Engineering]));
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('deleteTemplate')->table(), data: ['template_id' => $unused->id])
            ->assertNotified('Template "Spare template" deleted')
            ->callAction(TestAction::make('deleteTemplate')->table(), data: ['template_id' => $used->id])
            ->assertNotified('Template "Medium well" deleted');

        $this->assertNull(EngineeringTemplate::find($unused->id));

        $used->refresh();
        $this->assertFalse($used->is_active);
        $this->assertStringStartsWith('Medium well (removed', $used->name);
        $this->assertSame($used->id, $project->refresh()->engineering_template_id, 'The well keeps its stages.');
        $this->assertCount(2, $this->applying($project));
        $this->assertNull(WellType::where('slug', 'solar-well')->value('engineering_template_id'), 'New wells no longer start from it.');

        // The name is free again.
        $this->assertSame('Medium well', app(SaveStagesAsTemplate::class)->handle('Medium well', ['handover'])->name);
    }

    public function test_a_projects_stage_and_items_can_be_made_optional_or_required(): void
    {
        $project = $this->project();
        $stage = $this->stage($project, EngineeringStage::DrillingAndCompletion);
        $items = $stage->applicableDefinitions();
        $photos = $items->firstWhere('name', 'Drilling photographs');
        $this->assertNotNull($photos);
        $before = $stage->missingDeliverables();

        $this->actingAs(User::factory()->create(['role' => UserRole::Engineering]));
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callTableAction('requirements', $stage, data: [
                'requirement' => 'required',
                'items' => $items->mapWithKeys(fn ($d) => [(string) $d->id => $d->id !== $photos->id])->all(),
            ])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Requirements saved');

        $stage = $stage->fresh();
        $this->assertCount(count($before) - 1, $stage->missingDeliverables());
        $this->assertFalse($stage->applicableDefinitions()->firstWhere('id', $photos->id)->is_required);
        $this->assertTrue((bool) $photos->fresh()->is_required, 'The shared list is untouched.');
        $this->assertTrue((bool) $this->stage($this->project(), EngineeringStage::DrillingAndCompletion)
            ->applicableDefinitions()->firstWhere('id', $photos->id)->is_required, 'Other projects keep the template.');
        $this->assertSame(1, $stage->itemOverrides()->count(), 'Only the item that differs is kept.');

        // Back to the template's word: the override goes, and the stage can be optional.
        app(SetStageRequirements::class)->handle($stage, 'optional', [$photos->id => true]);
        $stage = $stage->fresh();
        $this->assertSame(0, $stage->itemOverrides()->count());
        $this->assertSame('optional', $stage->requirement);
        $this->assertSame([], $stage->missingDeliverables());
    }

    public function test_only_engineering_changes_requirements_and_not_on_a_settled_stage(): void
    {
        $project = $this->project();
        $stage = $this->stage($project, EngineeringStage::DrillingAndCompletion);

        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertTableActionHidden('requirements', $stage);

        $stage->update(['status' => ProjectEngineeringStage::APPROVED]);
        $this->expectExceptionMessage('already approved or not applicable');
        app(SetStageRequirements::class)->handle($stage->fresh(), 'optional', []);
    }

    public function test_only_the_two_ready_made_templates_stay_on_offer(): void
    {
        $this->assertEqualsCanonicalizing(
            ['Full well (all 17 stages)', 'Small well (5 stages)'],
            EngineeringTemplate::where('is_active', true)->pluck('name')->all(),
        );
        $this->assertFalse(WellType::whereHas('engineeringTemplate', fn ($q) => $q->where('is_active', false))->exists());
    }

    public function test_templates_and_deliverables_are_not_in_the_side_menu(): void
    {
        $this->get('/wells')
            ->assertOk()
            ->assertDontSee('Stage templates')
            ->assertDontSee('Stage deliverables');
    }

    public function test_a_template_is_created_with_its_stages_items_and_well_types(): void
    {
        $type = WellType::where('slug', 'shallow-solar')->firstOrFail();
        $stages = collect(EngineeringStage::cases())->map(fn (EngineeringStage $s) => [
            'stage' => $s->value,
            'sequence' => $s->sequence(),
            'requirement' => $s === EngineeringStage::Handover ? 'required' : 'not_applicable',
            'deliverables' => $s === EngineeringStage::Handover
                ? [['name' => 'Handover video', 'type' => 'video', 'minimum_count' => 1, 'is_required' => true, 'description' => null]]
                : [],
        ])->all();

        Livewire::test(CreateEngineeringTemplate::class)
            ->fillForm([
                'name' => 'Handover only',
                'is_active' => true,
                'well_type_ids' => [$type->id],
                'stages' => $stages,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = EngineeringTemplate::where('name', 'Handover only')->with('stages')->sole();
        $this->assertSame('1 of 17 stages', $template->summary());
        $this->assertSame($template->id, $type->refresh()->engineering_template_id);
        $this->assertSame(
            'handover',
            StageDeliverableDefinition::where('name', 'Handover video')->sole()->stage->value,
            'An item added under a template stage takes that stage.',
        );
    }
}
