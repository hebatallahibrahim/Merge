<?php

declare(strict_types=1);

namespace Tests\Feature\Engineering;

use App\Domain\Engineering\Actions\CheckFieldForm;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Actions\ReviseFieldForm;
use App\Domain\Engineering\Actions\SaveFieldForm;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Engineering\Support\FieldFormCatalogue;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\PartnerPermission;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\FieldFormsRelationManager;
use App\Filament\Support\FieldFormSchema;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The client's engineering field forms, E01 to E18 (received 19 November
 * 2026), filled in on screen and saved (client decision, 23 November):
 * a draft, handed in, then checked or sent back by a second person.
 */
class FieldFormsTest extends TestCase
{
    use RefreshDatabase;

    private User $engineer;

    /** A second engineer: a form is never signed by whoever recorded it. */
    private User $checker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);

        $this->engineer = User::factory()->create(['role' => UserRole::Engineering]);
        $this->checker = User::factory()->create(['role' => UserRole::Engineering]);
        $this->actingAs($this->engineer);
    }

    private function project(array $attributes = []): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => 'country_assigned',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            ...$attributes,
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    private function stage(Project $project, EngineeringStage $stage): ProjectEngineeringStage
    {
        return $project->engineeringStages()->where('stage', $stage->value)->firstOrFail();
    }

    private function save(Project $project, string $code, array $answers, bool $submit = false, ?FieldFormRecord $record = null): FieldFormRecord
    {
        return app(SaveFieldForm::class)->handle($project, $code, $answers, $record, $submit);
    }

    private function tab(Project $project)
    {
        return Livewire::test(FieldFormsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);
    }

    public function test_the_catalogue_holds_the_eighteen_forms_of_the_clients_workbook(): void
    {
        $forms = FieldFormCatalogue::all();

        // P01 to P03 are our own, for the form items the workbook has no sheet for.
        $this->assertSame(
            ['P01', 'P02', 'P03', ...array_map(fn (int $n): string => sprintf('E%02d', $n), range(1, 18))],
            array_keys($forms),
        );

        foreach ($forms as $form) {
            $keys = array_column(FieldFormCatalogue::fields($form), 'key');

            // A repeated key would have two fields write to one answer.
            $this->assertSame($keys, array_unique($keys), "{$form['code']} repeats a field key");
            $this->assertNotContains('asset_id', $keys);
            $this->assertNotContains('district', $keys);

            // Every form draws without error.
            $this->assertNotEmpty(FieldFormSchema::components($form));
        }

        // The sheets that name an approving engineer rather than a checker.
        $this->assertSame(
            ['E04', 'E09', 'E15', 'E17'],
            array_keys(array_filter($forms, fn (array $f): bool => $f['signer'] === FieldFormCatalogue::SIGNER_ENGINEER)),
        );

        // Reviews and changes belong to no single stage.
        $this->assertNull($forms['E17']['stage']);
        $this->assertNull($forms['E18']['stage']);
        $this->assertCount(4, FieldFormCatalogue::forStage(EngineeringStage::ConstructionAndInstallation));
    }

    public function test_a_form_is_saved_as_a_draft_and_keeps_only_what_the_sheet_asks(): void
    {
        $project = $this->project();

        $record = $this->save($project, 'E05', [
            'asset_id' => 'BH-01',
            'shift_date' => '2026-11-20',
            'end_depth' => '42.5',
            'outcome' => 'In progress',
            'not_on_the_sheet' => 'dropped',
            'log' => [
                ['from' => '0', 'to' => '12', 'formation' => 'Clay', 'extra' => 'dropped'],
                ['from' => '', 'to' => '', 'formation' => ''],
            ],
            'strikes' => [[]],
        ]);

        $this->assertSame(FieldFormRecord::DRAFT, $record->status);
        $this->assertSame('E05-001', $record->reference());
        $this->assertSame(FieldFormCatalogue::REVISION, $record->form_revision);
        $this->assertSame($this->engineer->id, $record->recorded_by);
        $this->assertSame($this->stage($project, EngineeringStage::DrillingAndCompletion)->id, $record->project_engineering_stage_id);

        $this->assertSame('BH-01', $record->data['asset_id']);
        $this->assertSame('42.5', $record->data['end_depth']);
        $this->assertArrayNotHasKey('not_on_the_sheet', $record->data);

        // Blank rows of a log are not kept; unknown columns are dropped.
        $this->assertCount(1, $record->data['log']);
        $this->assertArrayNotHasKey('extra', $record->data['log'][0]);
        $this->assertSame([], $record->data['strikes']);
    }

    public function test_records_of_one_form_are_numbered_per_project(): void
    {
        $project = $this->project();
        $other = $this->project();

        $this->assertSame('E05-001', $this->save($project, 'E05', ['shift_date' => '2026-11-20'])->reference());
        $this->assertSame('E05-002', $this->save($project, 'E05', ['shift_date' => '2026-11-21'])->reference());
        $this->assertSame('E08-001', $this->save($project, 'E08', ['sample_id' => 'S1'])->reference());
        $this->assertSame('E05-001', $this->save($other, 'E05', ['shift_date' => '2026-11-20'])->reference());
    }

    public function test_the_rows_a_sheet_prints_itself_are_kept_in_order(): void
    {
        $project = $this->project();
        $rows = FieldFormSchema::blank(FieldFormCatalogue::find('E14'))['readings'];

        $this->assertCount(10, $rows);
        $this->assertSame('Pump flow / head', $rows[0]['test']);

        $rows[0]['result'] = 'Pass';
        $rows[1]['test'] = 'Renamed by the user';

        $record = $this->save($project, 'E14', ['readings' => $rows]);

        $this->assertCount(10, $record->data['readings']);
        $this->assertSame('Pass', $record->data['readings'][0]['result']);
        // The printed column is the sheet's, not the user's.
        $this->assertSame('Start / stop controls', $record->data['readings'][1]['test']);
    }

    public function test_an_empty_form_cannot_be_handed_in(): void
    {
        $project = $this->project();

        try {
            $this->save($project, 'E14', ['asset_id' => 'BH-01'] + FieldFormSchema::blank(FieldFormCatalogue::find('E14')), submit: true);
            $this->fail('An empty form was handed in.');
        } catch (InvalidProjectTransition $e) {
            $this->assertStringContainsString('at least one field', $e->getMessage());
        }

        $this->assertSame(0, FieldFormRecord::count());
    }

    public function test_a_handed_in_form_is_fixed_until_it_is_sent_back_or_reopened(): void
    {
        $project = $this->project();
        $record = $this->save($project, 'E08', ['sample_id' => 'S1'], submit: true);

        $this->assertSame(FieldFormRecord::SUBMITTED, $record->status);
        $this->assertNotNull($record->submitted_at);

        $this->expectException(InvalidProjectTransition::class);
        $this->save($project, 'E08', ['sample_id' => 'S2'], record: $record);
    }

    public function test_a_second_person_checks_a_form_or_sends_it_back_with_a_reason(): void
    {
        $project = $this->project();
        $operations = User::factory()->create(['role' => UserRole::Operations]);

        $record = $this->save($project, 'E08', ['sample_id' => 'S1'], submit: true);
        app(CheckFieldForm::class)->handle($record, $operations, true, 'Matches the lab report.');

        $this->assertSame(FieldFormRecord::CHECKED, $record->refresh()->status);
        $this->assertSame($operations->id, $record->checked_by);
        $this->assertNotNull($record->checked_at);

        // Sending back needs a reason, and lets the author correct it.
        $second = $this->save($project, 'E08', ['sample_id' => 'S2'], submit: true);

        try {
            app(CheckFieldForm::class)->handle($second, $operations, false, '  ');
            $this->fail('A form was sent back without a reason.');
        } catch (InvalidProjectTransition) {
            $this->assertSame(FieldFormRecord::SUBMITTED, $second->refresh()->status);
        }

        app(CheckFieldForm::class)->handle($second, $operations, false, 'Unit missing on iron.');
        $this->assertSame(FieldFormRecord::RETURNED, $second->refresh()->status);

        $again = $this->save($project, 'E08', ['sample_id' => 'S2', 'lab_ref' => 'LAB-9'], submit: true, record: $second);
        $this->assertSame(FieldFormRecord::SUBMITTED, $again->status);
        $this->assertNull($again->checked_by);
        $this->assertNull($again->check_note);
    }

    public function test_forms_that_name_an_approving_engineer_are_signed_by_engineering_only(): void
    {
        $project = $this->project();
        $operations = User::factory()->create(['role' => UserRole::Operations]);
        $partner = User::factory()->create(['role' => UserRole::Partner]);

        $design = $this->save($project, 'E04', ['scope' => 'Drilling only'], submit: true);
        $sample = $this->save($project, 'E08', ['sample_id' => 'S1'], submit: true);

        $this->assertFalse(CheckFieldForm::maySign($design, $operations));
        $this->assertTrue(CheckFieldForm::maySign($design, $this->checker));
        // Never the person who recorded it.
        $this->assertFalse(CheckFieldForm::maySign($design, $this->engineer));
        $this->assertTrue(CheckFieldForm::maySign($sample, $operations));
        // A partner records; it never signs.
        $this->assertFalse(CheckFieldForm::maySign($sample, $partner));

        $this->expectException(InvalidProjectTransition::class);
        app(CheckFieldForm::class)->handle($design, $operations, true);
    }

    public function test_reopening_a_signed_form_makes_the_next_revision_and_clears_the_check(): void
    {
        $project = $this->project();
        $record = $this->save($project, 'E08', ['sample_id' => 'S1'], submit: true);
        app(CheckFieldForm::class)->handle($record, $this->checker, true);

        app(ReviseFieldForm::class)->handle($record->refresh());

        $record->refresh();
        $this->assertSame(FieldFormRecord::DRAFT, $record->status);
        $this->assertSame(2, $record->revision);
        $this->assertNull($record->checked_by);
        $this->assertSame('E08-001', $record->reference());

        // A draft has nothing to reopen.
        $this->expectException(InvalidProjectTransition::class);
        app(ReviseFieldForm::class)->handle($record);
    }

    public function test_handing_in_e02_counts_as_the_survey_stages_form_item(): void
    {
        $project = $this->project();
        $stage = $this->stage($project, EngineeringStage::HydrogeologicalSurvey);
        $item = 'Recommended drilling location and target depth';

        // The survey is optional for a solar well, and an optional stage
        // owes nothing; make it count so the item can be seen to be owed.
        $stage->update(['requirement' => 'required']);

        $this->assertSame('E02', StageDeliverableDefinition::where('name', $item)->whereNull('engineering_template_stage_id')->value('form_code'));
        $this->assertContains("{$item} (0 of 1)", $stage->missingDeliverables());

        // A draft is not evidence.
        $record = $this->save($project, 'E02', ['point_id' => 'VES-3', 'target_depth' => '80']);
        $this->assertContains("{$item} (0 of 1)", $stage->refresh()->missingDeliverables());

        $this->save($project, 'E02', ['point_id' => 'VES-3', 'target_depth' => '80'], submit: true, record: $record);

        $stage->refresh();
        $this->assertNotContains("{$item} (0 of 1)", $stage->missingDeliverables());
        $this->assertSame(ProjectEngineeringStage::IN_PROGRESS, $stage->status);
        $this->assertSame('form', $stage->submissions()->first()->metadata['source']);
        $this->assertSame('E02-001', $stage->submissions()->first()->metadata['location']);

        // Sent back: the evidence no longer counts.
        app(CheckFieldForm::class)->handle($record->refresh(), $this->checker, false, 'Coordinates are swapped.');
        $this->assertContains("{$item} (0 of 1)", $stage->refresh()->missingDeliverables());

        // Corrected and handed in again: it counts once more, as one item.
        $this->save($project, 'E02', ['point_id' => 'VES-3', 'target_depth' => '85'], submit: true, record: $record->refresh());
        $this->assertNotContains("{$item} (0 of 1)", $stage->refresh()->missingDeliverables());
        $this->assertSame(2, $stage->submissions()->count());
    }

    public function test_a_form_with_no_linked_item_hands_in_no_evidence(): void
    {
        $project = $this->project();
        $stage = $this->stage($project, EngineeringStage::DrillingAndCompletion);

        // E06 is filled in at this stage but no evidence item names it.
        $this->save($project, 'E06', ['completion_date' => '2026-11-20'], submit: true);

        $this->assertSame(0, $stage->submissions()->count());
        $this->assertSame(ProjectEngineeringStage::PENDING, $stage->refresh()->status);
    }

    public function test_a_closed_wells_forms_can_no_longer_change(): void
    {
        $project = $this->project(['status' => 'closed']);

        $this->expectException(InvalidProjectTransition::class);
        $this->save($project, 'E16', ['handover_date' => '2026-11-20']);
    }

    public function test_a_new_sheet_starts_with_the_wells_id_and_district(): void
    {
        $project = $this->project(['district' => 'Tharparkar']);

        $this->tab($project)
            ->mountAction(TestAction::make('fill_E08')->table())
            ->assertActionDataSet([
                'asset_id' => $project->project_id,
                'district' => 'Tharparkar',
                'recorded_by_name' => $this->engineer->name,
            ]);
    }

    public function test_the_field_forms_tab_saves_a_draft_and_hands_a_form_in(): void
    {
        $project = $this->project();

        $this->tab($project)
            ->callAction(TestAction::make('fill_E08')->table(), data: [
                'asset_id' => 'BH-01',
                'sample_id' => 'S1',
                'results' => [['parameter' => 'Iron', 'result' => '0.2', 'unit' => 'mg/L', 'finding' => 'Within criterion']],
            ])
            ->assertHasNoActionErrors();

        $record = FieldFormRecord::firstOrFail();
        $this->assertSame(FieldFormRecord::DRAFT, $record->status);
        $this->assertSame('S1', $record->data['sample_id']);
        $this->assertSame('Iron', $record->data['results'][0]['parameter']);
        $this->assertSame($this->engineer->name, $record->recorded_by_name);

        $this->tab($project)
            ->callTableAction('handIn', $record)
            ->assertHasNoTableActionErrors();

        $this->assertSame(FieldFormRecord::SUBMITTED, $record->refresh()->status);

        // Whoever recorded it is not offered the second signature.
        $this->tab($project)
            ->assertTableActionHidden('edit', $record)
            ->assertTableActionHidden('check', $record);

        $this->actingAs($this->checker);
        $this->tab($project)
            ->callTableAction('check', $record, data: ['note' => 'Agrees with the report.']);

        $this->assertSame(FieldFormRecord::CHECKED, $record->refresh()->status);
        $this->assertSame($this->checker->id, $record->checked_by);
    }

    public function test_save_and_hand_in_does_both_from_the_form_window(): void
    {
        $project = $this->project();

        $this->tab($project)
            ->callAction(TestAction::make('fill_E13')->table()->arguments(['submit' => true]), data: [
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-15',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(FieldFormRecord::SUBMITTED, FieldFormRecord::firstOrFail()->status);
    }

    public function test_a_viewer_reads_the_forms_but_cannot_fill_or_sign_them(): void
    {
        $project = $this->project();
        $record = $this->save($project, 'E08', ['sample_id' => 'S1'], submit: true);

        $this->actingAs(User::factory()->create(['role' => UserRole::Viewer]));

        $this->tab($project)
            ->assertCanSeeTableRecords([$record])
            ->assertActionHidden(TestAction::make('fill_E08')->table())
            ->assertTableActionVisible('open', $record)
            ->assertTableActionHidden('check', $record)
            ->assertTableActionHidden('return', $record)
            ->assertTableActionHidden('revise', $record);
    }

    public function test_a_partner_fills_forms_on_its_own_well_but_does_not_sign_them(): void
    {
        $partnerOrg = Implementer::where('name', 'Help In Need')->firstOrFail();
        $project = $this->project(['implementer_id' => $partnerOrg->id, 'status' => 'contracted']);

        $partner = User::factory()->create([
            'role' => UserRole::Partner,
            'implementer_id' => $partnerOrg->id,
            'partner_permissions' => [PartnerPermission::HandInEvidence->value],
        ]);

        $this->actingAs($partner);

        $this->tab($project)
            ->callAction(TestAction::make('fill_E05')->table()->arguments(['submit' => true]), data: [
                'shift_date' => '2026-11-20',
                'end_depth' => '30',
            ])
            ->assertHasNoActionErrors();

        $record = FieldFormRecord::firstOrFail();
        $this->assertSame(FieldFormRecord::SUBMITTED, $record->status);
        $this->assertSame($partner->id, $record->recorded_by);

        $this->tab($project)
            ->assertTableActionHidden('check', $record)
            ->assertTableActionHidden('return', $record);
    }

    public function test_nobody_signs_a_form_they_recorded(): void
    {
        $record = $this->save($this->project(), 'E08', ['sample_id' => 'S1'], submit: true);

        $this->assertFalse(CheckFieldForm::maySign($record, $this->engineer));

        $this->expectException(InvalidProjectTransition::class);
        app(CheckFieldForm::class)->handle($record, $this->engineer, true);
    }

    public function test_reopening_keeps_the_signed_version(): void
    {
        $record = $this->save($this->project(), 'E08', ['sample_id' => 'S1'], submit: true);
        app(CheckFieldForm::class)->handle($record, $this->checker, true, 'Matches the lab.');

        app(ReviseFieldForm::class)->handle($record->refresh());
        $this->save($record->project, 'E08', ['sample_id' => 'S1-corrected'], record: $record->refresh());

        $record->refresh();
        $this->assertSame('S1-corrected', $record->data['sample_id']);
        $this->assertCount(1, $record->versions);
        $this->assertSame(1, $record->versions[0]['revision']);
        $this->assertSame('S1', $record->versions[0]['data']['sample_id']);
        $this->assertSame($this->checker->id, $record->versions[0]['checked_by']);
    }

    public function test_a_partner_cannot_reopen_a_form_the_charity_recorded(): void
    {
        $partnerOrg = Implementer::where('name', 'Help In Need')->firstOrFail();
        $project = $this->project(['implementer_id' => $partnerOrg->id, 'status' => 'contracted']);
        $record = $this->save($project, 'E08', ['sample_id' => 'S1'], submit: true);

        $this->actingAs(User::factory()->create([
            'role' => UserRole::Partner,
            'implementer_id' => $partnerOrg->id,
            'partner_permissions' => [PartnerPermission::HandInEvidence->value],
        ]));

        $this->tab($project)->assertTableActionHidden('revise', $record);
    }
}
