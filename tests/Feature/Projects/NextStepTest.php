<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Contract\Actions\SignContract;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\Support\NextStep;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The project page says where a well is, what is holding it up, and offers
 * the button that moves it on, by the same rules the stage actions apply.
 */
class NextStepTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));
    }

    private function project(string $status = 'donation_received', float $received = 1000): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => $status === 'donation_received' ? null : Country::where('iso_code', 'PK')->value('id'),
            'status' => $status,
            'payment_status' => 'not_funded',
            'amount_received' => $received,
            'entry_source' => 'gift',
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    private function contracted(float $price, float $received): Project
    {
        $project = $this->project('country_assigned', $received);
        app(SignContract::class)->handle($project, Implementer::where('name', 'Help In Need')->firstOrFail(), overridePrice: $price);

        return $project->refresh();
    }

    private function settle(Project $project, EngineeringStage $stage): void
    {
        $project->engineeringStages()->where('stage', $stage->value)->update(['status' => ProjectEngineeringStage::APPROVED]);
    }

    public function test_a_new_gift_asks_for_its_country(): void
    {
        $project = $this->project();
        $step = NextStep::for($project);

        $this->assertSame('Choose the location', $step->title);
        $this->assertSame('assignCountry', $step->action);
        $this->assertSame(0, NextStep::milestone($project));
    }

    public function test_before_drilling_it_lists_money_and_both_gates_and_offers_funding_first(): void
    {
        $project = $this->contracted(price: 5000, received: 2996.50);
        $step = NextStep::for($project);

        $this->assertSame('Start drilling', $step->title);
        $this->assertSame(2, NextStep::milestone($project));
        $this->assertSame(
            ['At least 70% of the contract funded', 'Approval: Technical Feasibility Decision', 'Approval: Permits & Regulatory Approvals'],
            array_column($step->checks, 'label'),
        );
        $this->assertFalse($step->checks[0]['done']);
        $this->assertStringContainsString('$503.50 more needed', $step->checks[0]['detail']);
        $this->assertStringContainsString('Government or local permit', $step->checks[2]['detail']);

        // Money is what the stage buttons can fix, so that is the button offered.
        $this->assertSame('recordFunding', $step->action);
        $this->assertFalse($step->isReady());
    }

    public function test_once_everything_is_in_it_offers_start_execution(): void
    {
        $project = $this->contracted(price: 1000, received: 1000);
        $this->settle($project, EngineeringStage::FeasibilityDecision);
        $this->settle($project, EngineeringStage::PermitsAndApprovals);

        $step = NextStep::for($project);

        $this->assertTrue($step->isReady());
        $this->assertSame('startExecution', $step->action);
    }

    public function test_closing_waits_for_acceptance_and_handover(): void
    {
        $project = $this->project('inauguration');
        $step = NextStep::for($project);

        $this->assertSame('Close the project', $step->title);
        $this->assertSame(['Technical Acceptance recorded', 'Handover recorded'], array_column($step->checks, 'label'));
        $this->assertFalse($step->isReady());

        $this->settle($project, EngineeringStage::TechnicalAcceptance);
        $this->settle($project, EngineeringStage::Handover);

        $this->assertTrue(NextStep::for($project)->isReady());
    }

    public function test_the_project_page_shows_the_tracker_and_next_step_and_its_button_works(): void
    {
        $project = $this->project();

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertSee('Gift received')
            ->assertSee('Choose the location')
            ->assertActionVisible('assignCountry')
            ->callAction('assignCountry', data: [
                'method' => 'assigned_by_manager',
                'country_id' => Country::where('iso_code', 'PK')->value('id'),
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Choose the partner and sign the contract');

        $this->assertSame('country_assigned', $project->refresh()->status->getValue());
    }

    public function test_the_page_catches_up_when_the_engineering_tab_changes_something(): void
    {
        $project = $this->contracted(price: 1000, received: 1000);

        $page = Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertSee('Engineering tab, stage 4: ready for');

        $this->settle($project, EngineeringStage::FeasibilityDecision);

        $page->dispatch('project-updated')
            ->assertDontSee('Engineering tab, stage 4: ready for');
    }
}
