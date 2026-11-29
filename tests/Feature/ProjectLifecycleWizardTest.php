<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Project\Support\ProjectLifecycleBlueprint;
use App\Enums\UserRole;
use App\Filament\Pages\ProjectLifecycleWizard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectLifecycleWizardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_blueprint_matches_the_client_sheet(): void
    {
        $phases = ProjectLifecycleBlueprint::phases();

        $this->assertSame(
            ['Pre-Approval', 'Planning', 'Ongoing', 'Completed', 'Closed', 'Archived'],
            array_column($phases, 'label'),
        );

        // 51 steps in the sheet, hold loops included.
        $this->assertSame(51, ProjectLifecycleBlueprint::stepCount());
    }

    public function test_the_wizard_renders_every_phase(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));

        $this->get('/wells/lifecycle-wizard')->assertOk();

        Livewire::test(ProjectLifecycleWizard::class)
            ->assertSee('Pre-Approval')
            ->assertSee('Water Well Donation Registration')
            ->assertSee('Stakeholder Voting');
    }
}
