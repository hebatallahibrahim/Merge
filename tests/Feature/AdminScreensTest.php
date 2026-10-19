<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Resources\Donations\Pages\ListDonations;
use App\Filament\Resources\Implementers\ImplementerResource;
use App\Filament\Resources\Implementers\Pages\ListImplementers;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\SponsorshipItems\Pages\ListSponsorshipItems;
use App\Filament\Resources\SponsorshipItems\SponsorshipItemResource;
use App\Filament\Resources\StageDeliverables\Pages\ListStageDeliverableDefinitions;
use App\Filament\Resources\StageDeliverables\StageDeliverableDefinitionResource;
use App\Filament\Resources\WaitingList\Pages\ListWaitingListEntries;
use App\Filament\Resources\WaitingList\WaitingListEntryResource;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every screen in the sidebar opens, and every one can add a record.
 * Only Projects used to have a "New" button, so a gift or a partner
 * could not be entered by hand without knowing the address.
 */
class AdminScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));
    }

    /** @return array<string, array{class-string, class-string}> */
    public static function screens(): array
    {
        return [
            'projects' => [ListProjects::class, ProjectResource::class],
            'donations' => [ListDonations::class, DonationResource::class],
            'partners' => [ListImplementers::class, ImplementerResource::class],
            'waiting list' => [ListWaitingListEntries::class, WaitingListEntryResource::class],
            'form items' => [ListSponsorshipItems::class, SponsorshipItemResource::class],
            'stage deliverables' => [ListStageDeliverableDefinitions::class, StageDeliverableDefinitionResource::class],
        ];
    }

    #[DataProvider('screens')]
    public function test_the_screen_opens_and_can_add_a_record(string $page, string $resource): void
    {
        Livewire::test($page)->assertSuccessful()->assertActionVisible('create');

        $this->get($resource::getUrl('index'))->assertOk();
        $this->get($resource::getUrl('create'))->assertOk();
    }
}
