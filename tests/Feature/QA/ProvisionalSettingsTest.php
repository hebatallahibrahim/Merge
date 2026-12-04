<?php

declare(strict_types=1);

namespace Tests\Feature\QA;

use App\Enums\UserRole;
use App\Filament\Widgets\ProvisionalSettings;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The card of working defaults on Welcome says what is still open, and
 * no longer asks the client for what it already sets itself.
 */
class ProvisionalSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_card_lists_what_is_still_open(): void
    {
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));

        Livewire::test(ProvisionalSettings::class)
            ->assertSee('no longer holds drilling')
            ->assertSee('Who signs gates and decides changes')
            ->assertSee('Check the ticks on the Staff screen')
            ->assertDontSee('Engineering approval authority')
            ->assertSee('Stage deliverables');
    }
}
