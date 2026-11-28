<?php

declare(strict_types=1);

namespace Tests\Feature\QA;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Donation\Models\Donation;
use App\Domain\Engineering\Actions\DecideChangeRequest;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\TechnicalChange;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Implementer\Models\ImplementerPrice;
use App\Domain\Integration\Client\FakeVirtuousClient;
use App\Domain\Project\Actions\AdvanceProjectStage;
use App\Domain\Project\Actions\CloseProject;
use App\Domain\Project\Actions\CorrectProjectFunding;
use App\Domain\Project\Actions\RaiseProjectIssue;
use App\Domain\Project\Events\ProjectStageAdvanced;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\Closed;
use App\Domain\Project\States\Construction;
use App\Domain\Project\States\Inauguration;
use App\Domain\Project\Support\ArchiveChecklist;
use App\Domain\Project\Support\ProjectTimeline;
use App\Domain\Project\Support\WorkStatus;
use App\Domain\Report\Support\ProjectKpis;
use App\Enums\PartnerPermission;
use App\Enums\UserRole;
use App\Filament\Resources\Implementers\Pages\EditImplementer;
use App\Filament\Resources\Implementers\RelationManagers\PricesRelationManager;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Staff\StaffResource;
use App\Listeners\PushProjectUpdateToVirtuous;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The defects found when every requirement was checked against the code
 * on 24 November 2026, each pinned so it cannot come back.
 */
class VerificationFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $operations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);

        $this->operations = User::factory()->create(['role' => UserRole::Operations]);
        $this->actingAs($this->operations);
    }

    private function project(string $status = 'construction', array $attributes = []): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => $status,
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            ...$attributes,
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    public function test_nothing_is_queued_for_virtuous_while_the_push_is_off(): void
    {
        $this->assertFalse(config('services.virtuous.push_enabled'));
        Queue::fake();

        app(AdvanceProjectStage::class)->handle($this->project(), Inauguration::class);

        Queue::assertNothingPushed();
    }

    public function test_an_update_queued_before_the_switch_sends_nothing_while_the_push_is_off(): void
    {
        // Live holds updates queued before the switch existed; phase one
        // goes live without Virtuous (client, 28 November 2026).
        $fake = new FakeVirtuousClient;
        $project = $this->project('inauguration');
        $project->setRelation('donation', new Donation(['virtuous_gift_id' => 501, 'virtuous_contact_id' => 77]));

        (new PushProjectUpdateToVirtuous($fake))->handle(new ProjectStageAdvanced($project, new Construction($project), new Closed($project)));

        $this->assertSame([], $fake->calls);

        // The same update does go out once the push is switched on.
        config(['services.virtuous.push_enabled' => true]);
        (new PushProjectUpdateToVirtuous($fake))->handle(new ProjectStageAdvanced($project, new Construction($project), new Closed($project)));
        $this->assertNotSame([], $fake->calls);
    }

    public function test_a_hand_set_target_does_not_follow_the_well_into_its_next_stage(): void
    {
        $project = $this->project(attributes: ['stage_target_date' => today()->subWeek()->toDateString()]);
        $this->assertTrue(ProjectTimeline::isOverdue($project));

        app(AdvanceProjectStage::class)->handle($project, Inauguration::class);

        $project->refresh();
        $this->assertNull($project->stage_target_date);
        $this->assertFalse(ProjectTimeline::isOverdue($project));
    }

    public function test_cycle_time_leaves_out_wells_imported_after_the_work(): void
    {
        $this->project('closed', [
            'entry_source' => 'imported', 'closed_at' => today()->subMonth()->toDateString(),
            'completed_at' => today()->subMonth()->toDateString(),
        ]);

        $cycle = collect((new ProjectKpis)->figures())->firstWhere('key', 'cycle');

        $this->assertSame('—', $cycle['value']);
        $this->assertStringContainsString('over 0 wells', $cycle['basis']);
    }

    public function test_nobody_decides_a_change_request_they_raised(): void
    {
        $change = TechnicalChange::create([
            'project_id' => $this->project()->id, 'change_type' => 'site', 'status' => TechnicalChange::PENDING,
            'original_specification' => 'A', 'revised_specification' => 'B', 'technical_justification' => 'C',
            'requested_by' => $this->operations->id,
        ]);

        $this->assertFalse(DecideChangeRequest::mayDecide($change, $this->operations));
        $this->assertTrue(DecideChangeRequest::mayDecide($change, User::factory()->create(['role' => UserRole::Operations])));
    }

    public function test_a_contracted_wells_identity_and_place_are_locked_and_every_change_is_logged(): void
    {
        $project = $this->project();
        $original = $project->project_id;

        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->assertFormFieldDisabled('project_id')
            ->assertFormFieldDisabled('well_type_id')
            ->assertFormFieldDisabled('country_id')
            ->assertFormFieldDisabled('village');

        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));
        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->assertFormFieldEnabled('village')
            ->fillForm(['village' => 'Mithi'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($original, $project->refresh()->project_id);
        $log = DB::table('project_field_changes')->where('project_id', $project->id)->where('field', 'village')->first();
        $this->assertNotNull($log);
        $this->assertSame('Mithi', $log->new_value);
    }

    public function test_a_closed_well_is_edited_only_by_an_administrator(): void
    {
        $project = $this->project('closed');

        $this->assertFalse($this->operations->can('update', $project));
        $this->assertTrue(User::factory()->create(['role' => UserRole::Administrator])->can('update', $project));
    }

    public function test_funds_received_can_be_corrected_with_a_reason(): void
    {
        $finance = User::factory()->create(['role' => UserRole::Finance]);
        $project = $this->project(attributes: ['amount_received' => 5000, 'contracted_amount' => 1000]);

        try {
            app(CorrectProjectFunding::class)->handle($project, $finance, -6000, 'Typed wrong');
            $this->fail('Funds went below zero.');
        } catch (InvalidProjectTransition) {
            $this->assertSame('5000.00', (string) $project->refresh()->amount_received);
        }

        app(CorrectProjectFunding::class)->handle($project, $finance, -4500, 'Typed 5,000 instead of 500.');

        $project->refresh();
        $this->assertSame('500.00', (string) $project->amount_received);
        $this->assertSame('partially_funded', $project->payment_status->value);
        $this->assertSame(1, $project->payments()->where('note', 'like', 'Correction:%')->count());
    }

    public function test_a_rate_with_history_cannot_be_deleted_and_shows_its_history(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));
        $price = ImplementerPrice::firstOrFail();
        $price->update(['price' => (float) $price->price + 100]);

        Livewire::test(PricesRelationManager::class, ['ownerRecord' => $price->implementer, 'pageClass' => EditImplementer::class])
            ->assertTableActionHidden('delete', $price)
            ->assertTableActionVisible('history', $price);
    }

    public function test_uploaded_documents_are_private_and_need_access(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('project-documents/permit.pdf', 'PDF');

        $partnerOrg = Implementer::where('name', 'Help In Need')->firstOrFail();
        $project = $this->project(attributes: ['implementer_id' => $partnerOrg->id]);
        $document = ProjectDocument::create([
            'project_id' => $project->id, 'title' => 'Permit', 'type' => 'report',
            'source' => ProjectDocument::SOURCE_UPLOAD, 'file_path' => 'project-documents/permit.pdf', 'document_date' => today(),
        ]);

        $this->assertSame(route('documents.file', $document), $document->openUrl());
        $this->get($document->openUrl())->assertOk();

        // Signed out: redirected to the login page.
        auth()->logout();
        $this->get($document->openUrl())->assertRedirect();

        // A partner login without the Documents permission.
        $this->actingAs(User::factory()->create(['role' => UserRole::Partner, 'implementer_id' => $partnerOrg->id, 'partner_permissions' => []]));
        $this->get($document->openUrl())->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => UserRole::Partner, 'implementer_id' => $partnerOrg->id, 'partner_permissions' => [PartnerPermission::ViewDocuments->value]]));
        $this->get($document->openUrl())->assertOk();
    }

    public function test_old_public_uploads_are_moved_to_the_private_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put('project-documents/old.pdf', 'OLD');

        ProjectDocument::create([
            'project_id' => $this->project()->id, 'title' => 'Old', 'type' => 'report',
            'source' => ProjectDocument::SOURCE_UPLOAD, 'file_path' => 'project-documents/old.pdf', 'document_date' => today(),
        ]);

        $this->artisan('wms:secure-documents')->assertSuccessful();

        Storage::disk('public')->assertMissing('project-documents/old.pdf');
        Storage::disk('local')->assertExists('project-documents/old.pdf');
    }

    public function test_finance_cannot_change_engineering_evidence_on_the_documents_tab(): void
    {
        $project = $this->project();
        $stage = $project->engineeringStages()->first();
        $evidence = ProjectDocument::create([
            'project_id' => $project->id, 'engineering_stage_id' => $stage->id, 'title' => 'Drilling log', 'type' => 'report',
            'source' => ProjectDocument::SOURCE_LINK, 'url' => 'https://drive.example.com/log', 'document_date' => today(),
        ]);

        $this->actingAs(User::factory()->create(['role' => UserRole::Finance]));

        Livewire::test(DocumentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertTableActionHidden('edit', $evidence)
            ->assertTableActionHidden('delete', $evidence);
    }

    public function test_archiving_checks_the_reports_the_system_holds(): void
    {
        $project = $this->project('inauguration');
        $project->engineeringStages()->update(['status' => ProjectEngineeringStage::APPROVED]);
        $project = app(CloseProject::class)->handle($project->refresh());

        // The reports were booked on closing, so they are checked, not ticked.
        $this->assertSame([], ArchiveChecklist::confirmations($project));
        $gaps = ArchiveChecklist::gaps($project, []);
        $this->assertTrue(collect($gaps)->contains(fn (string $g): bool => str_contains($g, 'Final project report')));
    }

    public function test_a_blocker_needs_an_owner_and_a_target_date(): void
    {
        $this->expectException(InvalidProjectTransition::class);

        app(RaiseProjectIssue::class)->handle($this->project(), [
            'category' => 'permit', 'priority' => 'high', 'description' => 'Permit lapsed.', 'blocks_progress' => true,
        ]);
    }

    public function test_the_list_reads_work_status_without_a_query_per_well(): void
    {
        foreach (range(1, 5) as $i) {
            $this->project();
        }

        $projects = Project::query()->withWorkFacts()->get();

        DB::enableQueryLog();
        $projects->each(fn (Project $p) => [WorkStatus::of($p), ProjectTimeline::targetDate($p)]);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        // The stage durations are read once; nothing per well.
        $this->assertLessThanOrEqual(1, $queries);
    }

    public function test_only_administrators_manage_staff(): void
    {
        $this->assertFalse(StaffResource::canViewAny());

        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));
        $this->assertTrue(StaffResource::canViewAny());
        $this->get(StaffResource::getUrl('index'))->assertOk()->assertSee($this->operations->email);
    }
}
