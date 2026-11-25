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

        $this->get('/admin/projects')
            ->assertOk()
            ->assertSee('wms-top-menu', false)
            ->assertSee('Main Menu')
            ->assertSee('System Settings');

        $this->get('/admin/projects');
        $this->assertSame('Projects', TopMenu::activeGroup());
    }
}
