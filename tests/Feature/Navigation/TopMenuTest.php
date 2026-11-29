<?php

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use App\Enums\UserRole;
use App\Filament\Support\TopMenu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The menu bar across the top (CRS dashboard design, 24 November 2026):
 * it offers only the screens this person may open, and marks the group
 * of the screen they are on.
 */
class TopMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /** @return array<string, list<string>> */
    private function labels(): array
    {
        return collect(TopMenu::groups())
            ->mapWithKeys(fn (array $g): array => [$g['label'] => array_column($g['items'], 'label')])
            ->all();
    }

    public function test_an_administrator_sees_every_group(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));

        $menu = $this->labels();

        $this->assertSame(['Projects', 'Reports', 'System Settings'], array_keys($menu));
        $this->assertContains('Staff', $menu['System Settings']);
        $this->assertContains('Performance', $menu['Reports']);
    }

    public function test_a_partner_is_not_offered_staff_screens(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Partner]));

        $menu = $this->labels();

        $this->assertArrayNotHasKey('Reports', $menu);
        $this->assertNotContains('Staff', $menu['System Settings'] ?? []);
    }

    public function test_the_bar_is_on_the_page_and_marks_the_open_group(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));

        $this->get('/wells/projects')
            ->assertOk()
            ->assertSee('wms-top-menu', false)
            ->assertSee('Main Menu')
            ->assertSee('Explore Projects');

        $this->get('/wells/projects');
        $this->assertSame('Projects', TopMenu::activeGroup());
    }

    public function test_projects_opens_with_explore_and_add_new_and_folds_its_settings(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));

        $items = collect(TopMenu::groups())->firstWhere('label', 'Projects')['items'];

        $this->assertSame(['Explore Projects', 'Add New Project'], array_slice(array_column($items, 'label'), 0, 2));
        $this->assertSame(
            ['Stage durations', 'Donation form items'],
            collect($items)->where('section', 'Project Settings')->pluck('label')->all(),
        );
    }

    public function test_add_new_is_left_out_for_someone_who_cannot_create_projects(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Viewer]));

        $labels = array_column(collect(TopMenu::groups())->firstWhere('label', 'Projects')['items'], 'label');

        $this->assertContains('Explore Projects', $labels);
        $this->assertNotContains('Add New Project', $labels);
    }

    public function test_exactly_one_entry_is_lit_and_the_trail_names_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));

        $this->get('/wells/projects/create')->assertOk()->assertSee('Add New Project');

        $lit = collect(TopMenu::groups())->flatMap(fn (array $g) => $g['items'])->where('active', true);

        $this->assertSame(['Add New Project'], $lit->pluck('label')->values()->all());
        $this->assertSame(['Projects', 'Add New Project'], TopMenu::trail());
    }
}
