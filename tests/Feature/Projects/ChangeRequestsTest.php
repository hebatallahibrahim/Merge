<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Engineering\Actions\DecideChangeRequest;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Models\TechnicalChange;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\TechnicalChangesRelationManager;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Change requests of every kind (the client's Change Request Template of
 * 19 November 2026), decided by the role that owns that kind of change,
 * with the approved baseline kept when an approved change moves it.
 */
class ChangeRequestsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));
    }

    private function project(array $attributes = []): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => 'construction',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            ...$attributes,
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    private function change(Project $project, string $type, array $extra = []): TechnicalChange
    {
        return TechnicalChange::create([
            'project_id' => $project->id,
            'change_type' => $type,
            'original_specification' => 'As approved',
            'revised_specification' => 'As proposed',
            'technical_justification' => 'Site conditions differ.',
            'status' => TechnicalChange::PENDING,
            ...$extra,
        ]);
    }

    public function test_each_request_gets_a_unique_reference(): void
    {
        $project = $this->project();
        $first = $this->change($project, 'site');
        $second = $this->change($project, 'cost');

        $this->assertSame(sprintf('CR-%05d', $first->id), $first->refresh()->reference);
        $this->assertNotSame($first->reference, $second->refresh()->reference);
    }

    public function test_the_type_decides_who_may_approve(): void
    {
        $project = $this->project();
        $cost = $this->change($project, 'cost');
        $design = $this->change($project, 'design');

        $finance = User::factory()->create(['role' => UserRole::Finance]);
        $engineer = User::factory()->create(['role' => UserRole::Engineering]);
        $admin = User::factory()->create(['role' => UserRole::Administrator]);

        $this->assertTrue(DecideChangeRequest::mayDecide($cost, $finance));
        $this->assertFalse(DecideChangeRequest::mayDecide($cost, $engineer));
        $this->assertTrue(DecideChangeRequest::mayDecide($design, $engineer));
        $this->assertFalse(DecideChangeRequest::mayDecide($design, $finance));
        $this->assertTrue(DecideChangeRequest::mayDecide($cost, $admin));

        $this->expectException(InvalidProjectTransition::class);
        app(DecideChangeRequest::class)->handle($cost, $engineer, true);
    }

    public function test_an_approved_cost_change_moves_the_budget_and_keeps_the_baseline(): void
    {
        $project = $this->project(['approved_budget' => 9000]);
        $change = $this->change($project, 'cost', ['cost_impact' => 1200, 'funding_source' => 'General water fund']);

        app(DecideChangeRequest::class)->handle($change, User::factory()->create(['role' => UserRole::Finance]), true, 'Deeper well needed.');

        $this->assertSame('10200.00', (string) $project->refresh()->approved_budget);
        $this->assertEquals(['approved_budget' => 9000], $change->refresh()->baseline);
        $this->assertSame(TechnicalChange::APPROVED, $change->status);
    }

    public function test_an_approved_schedule_change_moves_the_target_date(): void
    {
        $project = $this->project(['stage_target_date' => '2026-12-01']);
        $change = $this->change($project, 'schedule', ['schedule_impact_days' => 14]);

        app(DecideChangeRequest::class)->handle($change, User::factory()->create(['role' => UserRole::Operations]), true);

        $this->assertSame('2026-12-15', $project->refresh()->stage_target_date->toDateString());
        $this->assertSame(['stage_target_date' => '2026-12-01'], $change->refresh()->baseline);
    }

    public function test_a_rejection_needs_a_reason_and_changes_nothing(): void
    {
        $project = $this->project(['approved_budget' => 9000]);
        $change = $this->change($project, 'cost', ['cost_impact' => 1200]);
        $finance = User::factory()->create(['role' => UserRole::Finance]);

        try {
            app(DecideChangeRequest::class)->handle($change, $finance, false);
            $this->fail('A change was rejected without a reason.');
        } catch (InvalidProjectTransition) {
            $this->assertSame(TechnicalChange::PENDING, $change->refresh()->status);
        }

        app(DecideChangeRequest::class)->handle($change, $finance, false, 'Not in the donor\'s restriction.');

        $this->assertSame(TechnicalChange::REJECTED, $change->refresh()->status);
        $this->assertSame('9000.00', (string) $project->refresh()->approved_budget);
    }

    public function test_a_change_is_requested_with_its_impact_from_the_tab(): void
    {
        $project = $this->project();

        Livewire::test(TechnicalChangesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('create')->table(), data: [
                'change_type' => 'partner',
                'technical_justification' => 'The partner has left the country.',
                'original_specification' => 'Help In Need',
                'revised_specification' => 'ALDIAA Society',
                'schedule_impact_days' => 30,
                'donor_restriction_impact' => 'None: same country.',
            ])
            ->assertHasNoActionErrors();

        $change = TechnicalChange::firstOrFail();
        $this->assertSame('partner', $change->change_type);
        $this->assertSame(30, $change->schedule_impact_days);
        $this->assertNotNull($change->reference);
    }
}
