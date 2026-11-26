<?php

declare(strict_types=1);

namespace Tests\Feature\QA;

use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Edit on the project's toolbar, and Save and Undo on edit pages
 * (26 November 2026: "where are edit, save and undo?").
 */
class EditToolbarTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));

        $this->project = Project::create([
            'project_id' => 'P-IH-WSH-2026-00901',
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => 'country_assigned',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            'village' => 'As saved',
        ]);
    }

    public function test_edit_is_on_the_project_toolbar(): void
    {
        Livewire::test(ViewProject::class, ['record' => $this->project->getRouteKey()])
            ->assertActionVisible('edit');
    }

    public function test_save_on_the_toolbar_saves(): void
    {
        Livewire::test(EditProject::class, ['record' => $this->project->getRouteKey()])
            ->fillForm(['village' => 'Changed from the toolbar'])
            ->callAction('saveChanges')
            ->assertHasNoFormErrors();

        $this->assertSame('Changed from the toolbar', $this->project->refresh()->village);
    }

    public function test_undo_puts_back_what_was_saved(): void
    {
        Livewire::test(EditProject::class, ['record' => $this->project->getRouteKey()])
            ->fillForm(['village' => 'Not wanted'])
            ->callAction('undoChanges')
            ->assertFormSet(['village' => 'As saved']);

        $this->assertSame('As saved', $this->project->refresh()->village);
    }
}
