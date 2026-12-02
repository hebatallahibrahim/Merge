<?php

declare(strict_types=1);

namespace Tests\Feature\Lifecycle;

use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Lifecycle\Models\ProjectLifecycleStep;
use App\Domain\Lifecycle\Support\LifecyclePhase;
use App\Domain\Lifecycle\Support\LifecycleTracker;
use App\Domain\Lifecycle\Support\StepStatus;
use App\Domain\Project\Actions\CancelProject;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;
use Tests\TestCase;

/**
 * The lifecycle's automatic updates must be accurate, cheap and never get
 * in the way of the change that triggered them (audit of 2 December 2026:
 * R-07, R-08, R-09).
 */
class LifecycleReliabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));
    }

    private function well(array $attributes = []): Project
    {
        $country = Country::where('iso_code', 'PK')->firstOrFail();
        $partner = Implementer::create(['name' => 'Drill Partner', 'is_active' => true]);
        $partner->countries()->sync([$country->id => ['is_active' => true]]);

        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'deep-water-well')->value('id'),
            'country_id' => $country->id,
            'implementer_id' => $partner->id,
            'status' => 'drilling',
            'payment_status' => 'not_funded',
            'contracted_amount' => 5000,
            'entry_source' => 'gift',
            ...$attributes,
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    /** @return list<string> */
    private function completed(Project $project): array
    {
        return ProjectLifecycleStep::where('project_id', $project->getKey())
            ->where('status', StepStatus::Completed->value)->orderBy('step')->pluck('step')->all();
    }

    public function test_cancelling_a_well_keeps_the_steps_it_had_completed(): void
    {
        $project = $this->well();
        app(LifecycleTracker::class)->sync($project);
        $before = $this->completed($project);
        $phase = $project->refresh()->lifecycle_phase;

        $this->assertNotSame([], $before);

        app(CancelProject::class)->handle($project, 'Survey said no');

        $project->refresh();
        $this->assertSame($before, $this->completed($project));
        $this->assertSame($phase, $project->lifecycle_phase);
        $this->assertNotSame(LifecyclePhase::PreApproval, $project->lifecycle_phase);
        $this->assertStringStartsWith('Cancelled', (string) $project->lifecycleSteps()->where('step', $project->lifecycle_step)->value('note'));
    }

    public function test_a_failing_lifecycle_update_does_not_fail_the_users_change(): void
    {
        Exceptions::fake();
        $project = $this->well();

        $this->app->instance(LifecycleTracker::class, new class
        {
            public function sync(): void
            {
                throw new RuntimeException('lifecycle broke');
            }
        });

        DB::transaction(fn () => $project->update(['payment_status' => 'fully_funded']));

        $this->assertSame('fully_funded', $project->fresh()->getRawOriginal('payment_status'));
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_each_well_is_updated_once_per_transaction(): void
    {
        $tracker = new class
        {
            /** @var array<int, int> */
            public array $calls = [];

            public function sync(Project $project): void
            {
                $this->calls[$project->getKey()] = ($this->calls[$project->getKey()] ?? 0) + 1;
            }
        };
        $this->app->instance(LifecycleTracker::class, $tracker);

        // A new well touches itself many times: its engineering stages and
        // more. Two of them in one transaction: two updates, not dozens.
        $wells = DB::transaction(fn () => [$this->well(), $this->well()]);

        $this->assertSame([$wells[0]->getKey() => 1, $wells[1]->getKey() => 1], $tracker->calls);
    }
}
