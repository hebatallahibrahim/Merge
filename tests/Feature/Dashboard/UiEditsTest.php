<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Domain\Donation\Models\Donation;
use App\Domain\Project\Models\Project;
use App\Enums\UserRole;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\SystemSettings;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Widgets\ActionQueues;
use App\Filament\Widgets\EngineeringGates;
use App\Filament\Widgets\LatestNotifications;
use App\Filament\Widgets\ProjectOverview;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** The client's "WMS UI edits" document of 28 November 2026. */
class UiEditsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Administrator]);
    }

    public function test_the_welcome_page_has_figures_and_notifications_on_top_then_approvals_and_queues(): void
    {
        $this->assertSame(
            [ProjectOverview::class, LatestNotifications::class, EngineeringGates::class, ActionQueues::class],
            collect([ActionQueues::class, EngineeringGates::class, LatestNotifications::class, ProjectOverview::class])
                ->sortBy(fn (string $widget): int => $widget::getSort())
                ->values()
                ->all(),
        );

        $this->assertSame(['default' => 1, 'lg' => 12], (new Dashboard)->getColumns());

        // Each row fills the twelve columns: figures 5 + notifications 7,
        // approvals 7 + queues 5. A span of 1 squeezed the figures into a
        // twelfth on the merge test copy (29 November 2026).
        $this->actingAs($this->admin());
        $this->assertSame(['default' => 'full', 'lg' => 5], (new ProjectOverview)->getColumnSpan());
        $this->assertSame(['default' => 'full', 'lg' => 7], (new LatestNotifications)->getColumnSpan());
        $this->assertSame(['default' => 'full', 'lg' => 7], (new EngineeringGates)->getColumnSpan());
        $this->assertSame(['default' => 'full', 'lg' => 5], (new ActionQueues)->getColumnSpan());

        $this->withoutVite();
        $this->actingAs($this->admin())->get('/wells')->assertOk();
    }

    public function test_the_side_menu_follows_the_clients_order_with_system_settings_last(): void
    {
        $this->actingAs($this->admin());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::getCurrentPanel()->boot();

        $labels = collect(Filament::getNavigation())
            ->flatMap(fn (NavigationGroup $group): array => collect($group->getItems())->all())
            ->map(fn ($item): string => $item->getLabel())
            ->values()
            ->all();

        $this->assertSame(
            ['Welcome', 'Projects', 'Donations', 'Partners', 'Waiting list', 'Performance', 'Lifecycle wizard', 'System Settings'],
            $labels,
        );
    }

    public function test_system_settings_lists_the_settings_screens(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(SystemSettings::class)
            ->assertOk()
            ->assertSee('Donation form items')
            ->assertSee('Stage durations')
            ->assertSee('Staff');
    }

    public function test_the_project_shows_its_donation_id_beside_the_project_id(): void
    {
        $donation = Donation::create([
            'reference' => 'DON-2026-00042', 'donor_name' => 'Ahmed Hassan',
            'quantity' => 1, 'amount' => 4559.42, 'currency' => 'USD', 'received_at' => now(),
        ]);

        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-00042',
            'donation_id' => $donation->id,
            'status' => 'donation_received',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
        ]);

        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertOk()
            ->assertSee('Project Information')
            ->assertSee('Donation ID')
            ->assertSee('DON-2026-00042');
    }

    /** Each card charts what lies behind its number (WMS d38829b, client 28 Nov 2026). */
    public function test_the_welcome_cards_chart_what_lies_behind_each_number(): void
    {
        $this->seed(ReferenceDataSeeder::class);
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
