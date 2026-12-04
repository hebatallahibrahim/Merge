<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Entering a well by hand must not skip the stage machine: only an
 * Administrator enters one past its first stage, with the facts that
 * stage needs, and every well starts its history (audit R-06).
 */
class CreateProjectFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);
    }

    private function wellType(): int
    {
        return WellType::where('slug', 'deep-water-well')->value('id');
    }

    public function test_operations_cannot_create_a_closed_or_funded_well(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));

        Livewire::test(CreateProject::class)
            ->assertFormFieldDisabled('status')
            ->assertFormFieldDisabled('payment_status')
            ->fillForm(['well_type_id' => $this->wellType(), 'status' => 'closed', 'payment_status' => 'fully_funded', 'amount_received' => 9000])
            ->call('create')
            ->assertHasNoFormErrors();

        $project = Project::latest('id')->firstOrFail();
        $this->assertSame('donation_received', $project->getRawOriginal('status'));
        $this->assertSame('not_funded', $project->getRawOriginal('payment_status'));
        $this->assertEquals(0, $project->amount_received);
        $this->assertSame(1, $project->statusHistory()->count());
    }

    public function test_an_administrator_entering_a_closed_well_must_give_its_country_and_closing_date(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));

        Livewire::test(CreateProject::class)
            ->fillForm(['well_type_id' => $this->wellType(), 'status' => 'closed', 'payment_status' => 'fully_funded'])
            ->call('create')
            ->assertHasFormErrors(['country_id' => 'required', 'closed_at' => 'required', 'implementer_id' => 'required']);

        Livewire::test(CreateProject::class)
            ->fillForm([
                'well_type_id' => $this->wellType(), 'status' => 'closed', 'payment_status' => 'fully_funded',
                'country_id' => Country::where('iso_code', 'PK')->value('id'), 'closed_at' => '2025-06-30',
                'implementer_id' => Implementer::where('name', 'Help In Need')->value('id'),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $project = Project::latest('id')->firstOrFail();
        $this->assertSame('closed', $project->getRawOriginal('status'));
        $history = $project->statusHistory()->sole();
        $this->assertNull($history->from_status);
        $this->assertSame('closed', $history->to_status);
    }
}
