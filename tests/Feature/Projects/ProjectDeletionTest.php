<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Actions\CancelProject;
use App\Domain\Project\Actions\RecordProjectFunding;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Deleting a well cascades to its payments and history, so only a well
 * entered by mistake may be deleted (audit R-05, 2 December 2026).
 */
class ProjectDeletionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);
        $this->admin = User::factory()->create(['role' => UserRole::Administrator]);
        $this->actingAs($this->admin);
    }

    private function well(string $status = 'donation_received'): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'deep-water-well')->value('id'),
            'country_id' => $status === 'donation_received' ? null : Country::where('iso_code', 'PK')->value('id'),
            'status' => $status,
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    public function test_a_well_entered_by_mistake_can_be_deleted_and_the_deletion_is_logged(): void
    {
        Log::spy();
        $project = $this->well();

        $this->assertTrue($this->admin->can('delete', $project));

        Livewire::test(ListProjects::class)->callTableBulkAction('delete', [$project]);

        $this->assertNull(Project::find($project->getKey()));
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === 'Project deleted'
            && $context['project_id'] === $project->project_id && $context['user_id'] === $this->admin->getKey());
    }

    public function test_a_funded_well_cannot_be_deleted(): void
    {
        $project = $this->well('closed');
        app(RecordProjectFunding::class)->handle($project, 1000.0);

        $this->assertFalse($this->admin->can('delete', $project->refresh()));

        Livewire::test(ListProjects::class)->callTableBulkAction('delete', [$project]);

        $this->assertNotNull(Project::find($project->getKey()));
        $this->assertSame(1, ProjectPayment::where('project_id', $project->getKey())->count());
    }

    public function test_a_well_with_stage_history_cannot_be_deleted(): void
    {
        $project = $this->well();
        app(CancelProject::class)->handle($project, 'Duplicate of another well');

        $this->assertFalse($this->admin->can('delete', $project->refresh()));
    }

    public function test_a_historical_well_past_its_first_stage_cannot_be_deleted(): void
    {
        // Imported wells arrive Closed, with no payments and no stage history.
        $this->assertFalse($this->admin->can('delete', $this->well('closed')));
    }

    public function test_only_an_administrator_deletes(): void
    {
        $this->assertFalse(User::factory()->create(['role' => UserRole::Operations])->can('delete', $this->well()));
    }
}
