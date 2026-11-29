<?php

declare(strict_types=1);

namespace Tests\Feature\Crs;

use App\Crs\Filament\Pages\Dashboard;
use App\Domain\Project\Models\Project;
use App\Enums\UserRole;
use App\Models\User;
use App\Platform\Wells\WellsPipelineWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The CRS dashboard's wells pipeline card (merge mockup, screen 3). */
class WellsPipelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $make = fn (string $id, string $status) => Project::create(['project_id' => $id, 'status' => $status, 'payment_status' => 'not_funded']);
        $make('P-IH-WSH-2026-06001', 'drilling');
        $make('P-IH-WSH-2026-06002', 'drilling');
        $make('P-IH-WSH-2026-06003', 'donation_received');
        $make('P-IH-WSH-2026-06004', 'closed');
    }

    private function crsUser(?UserRole $wellsRole): User
    {
        Role::findOrCreate('programs_operation', 'web');
        $user = User::factory()->create(['role' => $wellsRole]);
        $user->assignRole('programs_operation');

        return $user;
    }

    public function test_the_card_sits_on_the_crs_dashboard(): void
    {
        $this->assertContains(WellsPipelineWidget::class, (new Dashboard)->getWidgets());
    }

    public function test_it_counts_the_wells_at_each_stage_and_links_to_that_stage(): void
    {
        $this->actingAs($this->crsUser(UserRole::Operations));

        Livewire::test(WellsPipelineWidget::class)
            ->assertSee('Wells pipeline')
            ->assertSee('3 wells open · 1 done')
            ->assertSeeInOrder(['Donation Received', '1', 'Drilling', '2', 'Closed (done)', '1'])
            ->assertSee('filters%5Bstatus%5D%5Bvalues%5D%5B0%5D=drilling', false)
            ->assertSee('Open Water Wells');
    }

    public function test_someone_without_the_wells_module_sees_the_counts_but_no_links(): void
    {
        $this->actingAs($this->crsUser(null));

        Livewire::test(WellsPipelineWidget::class)
            ->assertSee('3 wells open')
            ->assertDontSee('filters%5Bstatus%5D', false)
            ->assertDontSee('Open Water Wells');
    }
}
