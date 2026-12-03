<?php

declare(strict_types=1);

namespace Tests\Feature\Implementers;

use App\Domain\Contract\Models\Contract;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Implementer\Models\ImplementerAgreement;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Implementers\Pages\EditImplementer;
use App\Filament\Resources\Implementers\RelationManagers\AgreementsRelationManager;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * An annual agreement with each partner beside the agreement each well
 * has (client, 3 December 2026): its signed copy, a print, and the well's
 * agreement naming the annual one it falls under.
 */
class AnnualAgreementsTest extends TestCase
{
    use RefreshDatabase;

    private Implementer $hin;

    private ImplementerAgreement $mou;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-05 09:00:00');
        $this->withoutVite();
        $this->seed(ReferenceDataSeeder::class);
        $this->actingAs(User::factory()->create(['role' => UserRole::Administrator]));

        $this->hin = Implementer::where('name', 'Help In Need')->firstOrFail();
        $this->mou = $this->hin->agreements()->sole();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function wellAgreement(string $ref, ?int $priceId = null, ?string $signed = null): Contract
    {
        $project = Project::create([
            'project_id' => 'P-PK-WSH-2026-'.$ref,
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'implementer_id' => $this->hin->id,
            'status' => 'construction',
            'payment_status' => 'not_funded',
        ]);

        return Contract::create([
            'reference' => 'CON-'.$ref,
            'project_id' => $project->id,
            'implementer_id' => $this->hin->id,
            'contracted_price' => 5000,
            'currency' => 'USD',
            'source_price_id' => $priceId,
            'signed_at' => $signed,
        ]);
    }

    public function test_a_wells_agreement_names_the_annual_agreement_it_falls_under(): void
    {
        $priced = $this->wellAgreement('00001', $this->mou->prices()->value('id'));
        $dated = $this->wellAgreement('00002', null, '2026-06-01');
        $outside = $this->wellAgreement('00003', null, '2025-06-01');

        $this->assertTrue($priced->annualAgreement()?->is($this->mou));
        $this->assertTrue($dated->annualAgreement()?->is($this->mou));
        $this->assertNull($outside->annualAgreement());

        $this->assertEqualsCanonicalizing(
            ['CON-00001', 'CON-00002'],
            $this->mou->contracts()->pluck('reference')->all(),
        );

        $this->get(route('agreements.print', $priced))
            ->assertOk()
            ->assertSee('Annual agreement')
            ->assertSee($this->mou->code);
    }

    public function test_the_annual_agreement_prints_with_its_rates_and_wells(): void
    {
        $this->wellAgreement('00001', $this->mou->prices()->value('id'));

        $this->get(route('partner-agreements.print', $this->mou))
            ->assertOk()
            ->assertSee('Annual agreement')
            ->assertSee($this->mou->code)
            ->assertSee('Agreed rates')
            ->assertSee('P-PK-WSH-2026-00001');

        $this->actingAs(User::factory()->create(['role' => UserRole::Partner]));
        $this->get(route('partner-agreements.print', $this->mou))->assertForbidden();
        $this->get(route('partner-agreements.file', $this->mou))->assertForbidden();
    }

    public function test_the_signed_copy_is_uploaded_privately_and_opened_by_staff(): void
    {
        Storage::fake('local');

        Livewire::test(AgreementsRelationManager::class, ['ownerRecord' => $this->hin, 'pageClass' => EditImplementer::class])
            ->assertSee('Annual agreements')
            ->callTableAction('edit', $this->mou, data: [
                'signed_file_path' => UploadedFile::fake()->create('mou-signed.pdf', 120, 'application/pdf'),
            ])
            ->assertHasNoTableActionErrors();

        $path = $this->mou->refresh()->signed_file_path;
        $this->assertNotNull($path);
        $this->assertStringStartsWith('partner-agreements/', $path);
        Storage::disk('local')->assertExists($path);

        $this->get(route('partner-agreements.file', $this->mou))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_no_signed_copy_is_a_404(): void
    {
        $this->get(route('partner-agreements.file', $this->mou))->assertNotFound();
    }
}
