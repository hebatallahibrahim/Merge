<?php

declare(strict_types=1);

namespace Tests\Feature\QA;

use App\Domain\Project\Models\Project;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Projects\RelationManagers\EngineeringStagesRelationManager;
use App\Filament\Resources\Projects\RelationManagers\FieldFormsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\IssuesRelationManager;
use App\Filament\Resources\Projects\RelationManagers\LifecycleRelationManager;
use App\Filament\Resources\Projects\RelationManagers\ReportsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\StageHistoryRelationManager;
use App\Filament\Widgets\ActionQueues;
use App\Filament\Widgets\EngineeringGates;
use App\Filament\Widgets\LatestNotifications;
use App\Filament\Widgets\ProjectOverview;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The client's "WMS UI edits" of 28 November 2026: Welcome in four
 * quarters, System Settings last in the side menu, and a shorter project
 * page with the Donation ID and the tabs under Project Information.
 */
class UiEditsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
    }

    public function test_welcome_reads_cards_notifications_approvals_then_queues(): void
    {
        $order = collect([ProjectOverview::class, LatestNotifications::class, EngineeringGates::class, ActionQueues::class])
            ->sortBy(fn (string $w): int => $w::getSort())
            ->values()
            ->all();

        $this->assertSame([ProjectOverview::class, LatestNotifications::class, EngineeringGates::class, ActionQueues::class], $order);

        foreach ($order as $widget) {
            $this->assertSame(1, (new $widget)->getColumnSpan(), "{$widget} takes a quarter, not the full width");
        }
    }

    public function test_the_side_menu_ends_with_system_settings(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));
        $this->get('/admin')->assertOk();

        $groups = collect(Filament::getNavigation())->map(fn ($g) => $g->getLabel())->values()->all();
        $this->assertSame('System Settings', end($groups));

        $top = collect(Filament::getNavigation())->first(fn ($g) => $g->getLabel() === null)
            ->getItems()->map(fn ($i) => $i->getLabel())->values()->all();
        $this->assertSame(['Welcome', 'Projects', 'Donations', 'Partners', 'Waiting list', 'Performance', 'Lifecycle wizard'], $top);
    }

    public function test_the_project_tabs_are_in_the_clients_order(): void
    {
        $relations = ProjectResource::getRelations();

        // Progress Tracking (the lifecycle, 1 December 2026) comes first; the
        // client's order of 28 November follows it unchanged.
        $this->assertSame(LifecycleRelationManager::class, $relations[0]);
        $this->assertSame(EngineeringStagesRelationManager::class, $relations[1]);
        $this->assertSame(FieldFormsRelationManager::class, $relations[2]);
        $this->assertSame(
            [IssuesRelationManager::class, ReportsRelationManager::class, StageHistoryRelationManager::class],
            array_slice($relations, 6, 3),
        );
    }

    public function test_the_project_page_shows_the_donation_id_in_a_folding_panel(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));

        $donation = DB::table('donations')->insertGetId([
            'reference' => 'DON-2026-04242',
            'donor_name' => 'A donor',
            'amount' => 500,
            'currency' => 'USD',
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-04242',
            'status' => 'donation_received',
            'payment_status' => 'not_funded',
            'donation_id' => $donation,
        ]);

        $this->get(ProjectResource::getUrl('view', ['record' => $project]))
            ->assertOk()
            ->assertSee('Project Information')
            ->assertSee('Donation ID')
            ->assertSee('DON-2026-04242')
            ->assertSee('Location &amp; Partner', false)
            ->assertSee('Ownership &amp; Next Action', false);
    }

    public function test_the_welcome_cards_chart_what_lies_behind_each_number(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));

        $make = fn (string $id, string $status, array $extra = []) => Project::create([
            'project_id' => $id, 'status' => $status, 'payment_status' => 'not_funded', ...$extra,
        ]);
        $make('P-IH-WSH-2026-05001', 'drilling', ['country_id' => DB::table('countries')->value('id')]);
        $make('P-IH-WSH-2026-05002', 'donation_received');
        $make('P-IH-WSH-2026-05003', 'closed', ['closed_at' => now()->subYear()->toDateString()]);

        Livewire::withoutLazyLoading()->test(ProjectOverview::class)
            ->assertSeeInOrder(['Awaiting country', '1', 'Under a week', '1'])
            ->assertSeeInOrder(['Active projects', '2', 'Donation Received', '1', 'Drilling', '1'])
            ->assertSeeInOrder(['Completed', '1', (string) (now()->year - 1)])
            ->assertSee('0 completed this year');
    }
}
