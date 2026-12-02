<?php

declare(strict_types=1);

namespace Tests\Feature\QA;

use App\Domain\Contract\Actions\SignContract;
use App\Domain\Contract\Models\Contract;
use App\Domain\Donation\Models\Donation;
use App\Domain\Engineering\Actions\ApproveEngineeringStage;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Actions\SubmitStageDeliverable;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Implementer\Models\ImplementerPrice;
use App\Domain\Integration\Models\VirtuousWebhookEvent;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Actions\AdvanceProjectStage;
use App\Domain\Project\Actions\AssignCountry;
use App\Domain\Project\Actions\CancelProject;
use App\Domain\Project\Actions\CloseProject;
use App\Domain\Project\Actions\CreateProjectsFromDonation;
use App\Domain\Project\Actions\ImportCrsWellProjects;
use App\Domain\Project\Actions\ImportHistoricalProjects;
use App\Domain\Project\Actions\ProcessHistoricalImport;
use App\Domain\Project\Actions\RecordProjectFunding;
use App\Domain\Project\Actions\StartExecution;
use App\Domain\Project\Exceptions\InvalidProjectTransition;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\Closed;
use App\Domain\Project\States\Construction;
use App\Domain\Project\States\Inauguration;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Domain\WaitingList\Models\WaitingListEntry;
use App\Enums\UserRole;
use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Resources\Donations\Pages\CreateDonation;
use App\Filament\Resources\Donations\Pages\EditDonation;
use App\Filament\Resources\Donations\Pages\ListDonations;
use App\Filament\Resources\Implementers\ImplementerResource;
use App\Filament\Resources\Implementers\Pages\CreateImplementer;
use App\Filament\Resources\Implementers\Pages\EditImplementer;
use App\Filament\Resources\Implementers\Pages\ListImplementers;
use App\Filament\Resources\Implementers\RelationManagers\PricesRelationManager;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Projects\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\EngineeringStagesRelationManager;
use App\Filament\Resources\Projects\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\TechnicalChangesRelationManager;
use App\Filament\Resources\SponsorshipItems\Pages\CreateSponsorshipItem;
use App\Filament\Resources\SponsorshipItems\Pages\EditSponsorshipItem;
use App\Filament\Resources\SponsorshipItems\Pages\ListSponsorshipItems;
use App\Filament\Resources\SponsorshipItems\SponsorshipItemResource;
use App\Filament\Resources\StageDeliverables\Pages\CreateStageDeliverableDefinition;
use App\Filament\Resources\StageDeliverables\Pages\EditStageDeliverableDefinition;
use App\Filament\Resources\StageDeliverables\Pages\ListStageDeliverableDefinitions;
use App\Filament\Resources\StageDeliverables\StageDeliverableDefinitionResource;
use App\Filament\Resources\WaitingList\Pages\CreateWaitingListEntry;
use App\Filament\Resources\WaitingList\Pages\EditWaitingListEntry;
use App\Filament\Resources\WaitingList\Pages\ListWaitingListEntries;
use App\Filament\Resources\WaitingList\WaitingListEntryResource;
use App\Filament\Widgets\EngineeringGates;
use App\Filament\Widgets\LatestNotifications;
use App\Filament\Widgets\ProjectOverview;
use App\Filament\Widgets\ProvisionalSettings;
use App\Jobs\ProcessVirtuousGift;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\SponsorshipItemSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Throwable;

/**
 * QA pass over the core (older) features, written to break them.
 *
 * Failing tests here are deliberate bug reports: each one is named after
 * the behaviour it expects, and its message says what actually happened.
 */
class CoreFlowsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private static int $sequence = 0;

    /** @var array<string, Project> Awkward projects every screen must cope with. */
    private array $edge = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([
            ReferenceDataSeeder::class,
            WellTypeStageSeeder::class,
            StageDeliverableSeeder::class,
            SponsorshipItemSeeder::class,
        ]);

        $this->admin = User::factory()->create(['role' => UserRole::Administrator]);
        $this->actingAs($this->admin);
    }

    // =================================================================
    // Helpers
    // =================================================================

    /** @return array<string, array{UserRole}> */
    public static function roles(): array
    {
        $out = [];
        foreach (UserRole::cases() as $role) {
            // A partner sees only its own wells; PartnerAccessTest covers it.
            if ($role->isPartner()) {
                continue;
            }

            $out[$role->value] = [$role];
        }

        return $out;
    }

    private function signInAs(UserRole $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    private function type(string $slug): WellType
    {
        return WellType::where('slug', $slug)->firstOrFail();
    }

    private function pakistan(): Country
    {
        return Country::where('iso_code', 'PK')->firstOrFail();
    }

    private function region(string $name): Region
    {
        return Region::where('name', $name)->firstOrFail();
    }

    private function hin(): Implementer
    {
        return Implementer::where('name', 'Help In Need')->firstOrFail();
    }

    private function project(array $attributes = [], bool $stages = true): Project
    {
        $project = Project::create(array_merge([
            'project_id' => 'QA-'.str_pad((string) ++self::$sequence, 5, '0', STR_PAD_LEFT),
            'well_type_id' => $this->type('deep-water-well')->id,
            'country_id' => $this->pakistan()->id,
            'status' => 'country_assigned',
            'payment_status' => 'not_funded',
            'amount_received' => 0,
            'entry_source' => 'gift',
        ], $attributes));

        if ($stages) {
            app(InitialiseEngineeringStages::class)->handle($project);
        }

        return $project->refresh();
    }

    private function stage(Project $project, EngineeringStage $stage): ProjectEngineeringStage
    {
        return $project->engineeringStages()->where('stage', $stage->value)->firstOrFail();
    }

    private function settle(Project $project, EngineeringStage ...$stages): void
    {
        foreach ($stages as $stage) {
            $this->stage($project, $stage)->forceFill(['status' => ProjectEngineeringStage::APPROVED])->save();
        }
    }

    /** Contracted, fully funded, every pre-drilling gate signed off. */
    private function readyToDrill(): Project
    {
        $project = $this->project(['region_id' => $this->region('Sindh')->id, 'amount_received' => 1000]);
        app(SignContract::class)->handle($project, $this->hin(), overridePrice: 1000);
        $this->settle($project, EngineeringStage::FeasibilityDecision, EngineeringStage::PermitsAndApprovals);

        return $project->refresh();
    }

    private function atStatus(string $status, array $attributes = []): Project
    {
        return $this->project(array_merge([
            'status' => $status,
            'implementer_id' => $this->hin()->id,
            'contracted_amount' => 1000,
            'amount_received' => 1000,
            'payment_status' => 'fully_funded',
        ], $attributes));
    }

    /** Runs something that may be refused in any way; the caller checks the database afterwards. */
    private function attempt(callable $step): ?Throwable
    {
        try {
            $step();
        } catch (Throwable $e) {
            return $e;
        }

        return null;
    }

    /** Asserts a domain refusal is the friendly exception, naming what was thrown instead. */
    private function assertFriendlyRefusal(?Throwable $e, string $what): void
    {
        $this->assertNotNull($e, "{$what}: expected a refusal, but it was allowed.");
        $this->assertInstanceOf(
            InvalidProjectTransition::class,
            $e,
            "{$what}: refused with ".($e ? get_class($e).' ("'.$e->getMessage().'")' : 'nothing')
                .' instead of InvalidProjectTransition.',
        );
    }

    /** Realistic, awkward data: demo projects plus every gap a screen must survive. */
    private function seedRealisticData(): void
    {
        $this->seed(DemoSeeder::class);

        $this->edge['no country'] = $this->project(['country_id' => null, 'status' => 'donation_received']);
        $this->edge['no well type'] = $this->project(['country_id' => null, 'well_type_id' => null, 'status' => 'donation_received']);
        $this->edge['no well type, country set'] = $this->project(['well_type_id' => null, 'status' => 'country_assigned']);
        $this->edge['no partner'] = $this->project(['status' => 'country_assigned']);
        $this->edge['no stages at all'] = $this->project(['status' => 'drilling', 'entry_source' => 'manual'], stages: false);
        $this->edge['cancelled'] = $this->atStatus('cancelled', ['cancellation_reason' => 'Survey said no', 'closed_at' => now()]);
        $this->edge['closed'] = $this->atStatus('closed', ['closed_at' => now(), 'completed_at' => now()]);
        $this->edge['inauguration'] = $this->atStatus('inauguration');

        // Imported through the real importers.
        app(ImportHistoricalProjects::class)->handle([[
            'project_id' => 'HIST-0001', 'country' => 'Ghana', 'well_type' => 'Solar Well',
            'partner' => 'ALDIAA SOCIETY', 'status' => 'closed', 'contracted_amount' => '4,500',
            'amount_received' => '4500', 'closed_at' => '2024-05-01', 'donor_name' => 'Old Donor',
        ]], documents: [[
            'project_id' => 'HIST-0001', 'title' => 'Report', 'type' => 'report', 'url' => 'https://drive.example.com/h1',
        ]]);
        $this->edge['imported (historical)'] = Project::where('project_id', 'HIST-0001')->firstOrFail();

        app(ImportCrsWellProjects::class)->handle([[
            'Program Code' => 'P-IH-WSH-2025-00777', 'Program Name' => 'Ongoing well', 'Country' => 'Pakistan',
            'Partner' => '-', 'Status' => 'Ongoing', 'Donor Cost' => '-', 'Award Amount' => '-', 'Wells' => '1',
        ]], dryRun: false);
        $this->edge['imported (CRS, no partner, no money)'] = Project::where('project_id', 'P-IH-WSH-2025-00777')->firstOrFail();

        // A gift whose item does not fix the type, and a queue entry for any type.
        Donation::create(['reference' => 'QA-DON-NOITEM', 'quantity' => 2, 'amount' => 10, 'currency' => 'USD', 'received_at' => now()]);
        WaitingListEntry::create(['country_id' => $this->pakistan()->id, 'priority' => 1, 'is_active' => true]);
    }

    // =================================================================
    // 1. Every screen renders for every role
    // =================================================================

    #[DataProvider('roles')]
    public function test_every_admin_screen_renders_for_role(UserRole $role): void
    {
        $this->seedRealisticData();
        $this->signInAs($role);

        $managesProjects = $role->managesProjects();
        $urls = ['/admin' => 200];

        foreach ([
            ProjectResource::class, DonationResource::class, ImplementerResource::class,
            SponsorshipItemResource::class, StageDeliverableDefinitionResource::class, WaitingListEntryResource::class,
        ] as $resource) {
            $urls[$resource::getUrl('index')] = 200;
            // Every resource's create and edit screens belong to project managers
            // (see the policies in app/Policies); other roles get a 403.
            $urls[$resource::getUrl('create')] = $managesProjects ? 200 : 403;

            /** @var class-string<Model> $model */
            $model = $resource::getModel();
            foreach ($model::query()->get() as $record) {
                if ($resource === ProjectResource::class) {
                    $urls[$resource::getUrl('view', ['record' => $record])] = 200;
                }
                // Rate managers also edit partners, because the rates live there.
                $mayEdit = $managesProjects || ($resource === ImplementerResource::class && $role->managesRates());

                // A closed or cancelled well's record is settled: only an
                // Administrator may still correct it (24 November 2026).
                if ($resource === ProjectResource::class && $record->status->isTerminal()) {
                    $mayEdit = $role === UserRole::Administrator;
                }
                $urls[$resource::getUrl('edit', ['record' => $record])] = $mayEdit ? 200 : 403;
            }
        }

        $problems = [];
        foreach ($urls as $url => $expected) {
            $response = $this->get($url);
            if ($response->getStatusCode() !== $expected) {
                $problems[] = "{$url} => {$response->getStatusCode()} (expected {$expected})"
                    .($response->exception ? ': '.get_class($response->exception).': '.$response->exception->getMessage() : '');
            }
        }

        $this->assertSame([], $problems, 'Screens that did not render for '.$role->label().":\n".implode("\n", $problems));
    }

    #[DataProvider('roles')]
    public function test_dashboard_widgets_and_project_tabs_render_for_role(UserRole $role): void
    {
        $this->seedRealisticData();
        $this->signInAs($role);

        $problems = [];
        $try = function (string $what, callable $render) use (&$problems): void {
            if ($e = $this->attempt($render)) {
                $problems[] = "{$what}: ".get_class($e).': '.$e->getMessage();
            }
        };

        foreach ([ProjectOverview::class, EngineeringGates::class, LatestNotifications::class, ProvisionalSettings::class] as $widget) {
            $try(class_basename($widget), fn () => Livewire::test($widget)->assertSuccessful());
        }

        foreach (Project::all() as $project) {
            foreach ([EngineeringStagesRelationManager::class, DocumentsRelationManager::class,
                TechnicalChangesRelationManager::class, PaymentsRelationManager::class] as $tab) {
                $try(class_basename($tab).' on '.$project->project_id, fn () => Livewire::test($tab, [
                    'ownerRecord' => $project, 'pageClass' => ViewProject::class,
                ])->assertSuccessful());
            }
        }

        foreach (Implementer::all() as $partner) {
            $try('Agreed rates of '.$partner->name, fn () => Livewire::test(PricesRelationManager::class, [
                'ownerRecord' => $partner, 'pageClass' => EditImplementer::class,
            ])->assertSuccessful());
        }

        $this->assertSame([], $problems, 'Components that failed for '.$role->label().":\n".implode("\n", $problems));
    }

    // =================================================================
    // 2. Viewer is read-only
    // =================================================================

    /** @return array<string, array{string}> */
    public static function resources(): array
    {
        return [
            'projects' => ['projects'],
            'donations' => ['donations'],
            'partners' => ['partners'],
            'form items' => ['form items'],
            'stage deliverables' => ['stage deliverables'],
            'waiting list' => ['waiting list'],
        ];
    }

    /**
     * @return array{model: class-string<Model>, list: string, create: string, edit: string,
     *     createData: array<string, mixed>, editData: array<string, mixed>, field: string, record: callable(): Model}
     */
    private function spec(string $key): array
    {
        $pk = $this->pakistan()->id;

        return match ($key) {
            'projects' => [
                'model' => Project::class, 'list' => ListProjects::class, 'create' => CreateProject::class, 'edit' => EditProject::class,
                'createData' => ['well_type_id' => $this->type('solar-well')->id, 'status' => 'donation_received', 'payment_status' => 'not_funded'],
                'editData' => ['village' => 'Changed by QA'], 'field' => 'village',
                // Only a well still at its first stage may be deleted (audit R-05).
                'record' => fn () => $this->project(['status' => 'donation_received', 'country_id' => null]),
            ],
            'donations' => [
                'model' => Donation::class, 'list' => ListDonations::class, 'create' => CreateDonation::class, 'edit' => EditDonation::class,
                'createData' => ['reference' => 'QA-NEW', 'quantity' => 1, 'amount' => 100, 'currency' => 'USD', 'received_at' => now()->toDateTimeString()],
                'editData' => ['donor_name' => 'Changed by QA'], 'field' => 'donor_name',
                'record' => fn () => Donation::create(['reference' => 'QA-D', 'quantity' => 1, 'amount' => 50, 'currency' => 'USD', 'received_at' => now()]),
            ],
            'partners' => [
                'model' => Implementer::class, 'list' => ListImplementers::class, 'create' => CreateImplementer::class, 'edit' => EditImplementer::class,
                'createData' => ['name' => 'QA New Partner', 'countries' => [$pk], 'is_active' => true],
                'editData' => ['name' => 'Changed by QA'], 'field' => 'name',
                'record' => function () use ($pk) {
                    $p = Implementer::create(['name' => 'QA Partner', 'is_active' => true]);
                    $p->countries()->attach($pk, ['is_active' => true]);

                    return $p;
                },
            ],
            'form items' => [
                'model' => SponsorshipItem::class, 'list' => ListSponsorshipItems::class, 'create' => CreateSponsorshipItem::class, 'edit' => EditSponsorshipItem::class,
                'createData' => ['external_name' => 'QA New Item', 'creates_project' => true, 'is_active' => true],
                'editData' => ['external_name' => 'Changed by QA'], 'field' => 'external_name',
                'record' => fn () => SponsorshipItem::create(['external_name' => 'QA Item', 'creates_project' => false, 'is_active' => true]),
            ],
            'stage deliverables' => [
                'model' => StageDeliverableDefinition::class, 'list' => ListStageDeliverableDefinitions::class,
                'create' => CreateStageDeliverableDefinition::class, 'edit' => EditStageDeliverableDefinition::class,
                'createData' => ['stage' => EngineeringStage::Handover->value, 'name' => 'QA New Deliverable', 'type' => 'document', 'minimum_count' => 1, 'is_required' => true],
                'editData' => ['name' => 'Changed by QA'], 'field' => 'name',
                'record' => fn () => StageDeliverableDefinition::create([
                    'stage' => EngineeringStage::Handover->value, 'name' => 'QA Deliverable', 'type' => 'document',
                    'minimum_count' => 1, 'is_required' => false, 'is_provisional' => true,
                ]),
            ],
            'waiting list' => [
                'model' => WaitingListEntry::class, 'list' => ListWaitingListEntries::class, 'create' => CreateWaitingListEntry::class, 'edit' => EditWaitingListEntry::class,
                'createData' => ['country_id' => $pk, 'priority' => 7, 'is_active' => true],
                'editData' => ['note' => 'Changed by QA'], 'field' => 'note',
                'record' => fn () => WaitingListEntry::create(['country_id' => $pk, 'priority' => 50, 'is_active' => true]),
            ],
        };
    }

    /** Proves the data used below is valid, so a Viewer's failure means refusal, not bad input. */
    #[DataProvider('resources')]
    public function test_an_administrator_can_create_edit_and_delete(string $key): void
    {
        $spec = $this->spec($key);
        $model = $spec['model'];

        $before = $model::count();
        Livewire::test($spec['create'])->fillForm($spec['createData'])->call('create')->assertHasNoFormErrors();
        $this->assertSame($before + 1, $model::count());

        $record = ($spec['record'])();
        Livewire::test($spec['edit'], ['record' => $record->getRouteKey()])
            ->fillForm($spec['editData'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Changed by QA', $record->refresh()->{$spec['field']});

        Livewire::test($spec['list'])->callTableBulkAction('delete', [$record]);
        $this->assertNull($model::find($record->getKey()));
    }

    #[DataProvider('resources')]
    public function test_a_viewer_cannot_create(string $key): void
    {
        $spec = $this->spec($key);
        $model = $spec['model'];
        $this->signInAs(UserRole::Viewer);
        $before = $model::count();

        $this->attempt(fn () => Livewire::test($spec['create'])->fillForm($spec['createData'])->call('create'));

        $this->assertSame($before, $model::count(), "A Viewer created a record on {$key}.");
    }

    #[DataProvider('resources')]
    public function test_a_viewer_cannot_edit(string $key): void
    {
        $spec = $this->spec($key);
        $record = ($spec['record'])();
        $original = $record->{$spec['field']};
        $this->signInAs(UserRole::Viewer);

        $this->attempt(fn () => Livewire::test($spec['edit'], ['record' => $record->getRouteKey()])
            ->fillForm($spec['editData'])->call('save'));

        $this->assertSame($original, $record->refresh()->{$spec['field']}, "A Viewer edited a record on {$key}.");
    }

    #[DataProvider('resources')]
    public function test_a_viewer_cannot_delete(string $key): void
    {
        $spec = $this->spec($key);
        $record = ($spec['record'])();
        $this->signInAs(UserRole::Viewer);

        $this->attempt(fn () => Livewire::test($spec['list'])->callTableBulkAction('delete', [$record]));

        $this->assertNotNull($spec['model']::find($record->getKey()), "A Viewer deleted a record on {$key}.");
    }

    public function test_a_viewer_cannot_import_historical_projects(): void
    {
        $this->signInAs(UserRole::Viewer);

        Livewire::test(ListProjects::class)
            ->assertActionHidden(TestAction::make('importHistorical')->table());
    }

    public function test_a_viewer_cannot_split_a_donation_into_projects(): void
    {
        $item = SponsorshipItem::where('creates_project', true)->whereNotNull('well_type_id')->firstOrFail();
        $donation = Donation::create(['reference' => 'QA-SPLIT', 'sponsorship_item_id' => $item->id, 'quantity' => 2,
            'amount' => 200, 'currency' => 'USD', 'received_at' => now()]);
        $this->signInAs(UserRole::Viewer);

        $this->attempt(fn () => Livewire::test(ListDonations::class)->callTableAction('createProjects', $donation));

        $this->assertSame(0, $donation->projects()->count(), 'A Viewer created projects from a donation.');
    }

    #[DataProvider('nonRateRoles')]
    public function test_only_rate_managers_can_add_an_agreed_rate(UserRole $role): void
    {
        $this->signInAs($role);
        $before = ImplementerPrice::count();

        $this->attempt(fn () => Livewire::test(PricesRelationManager::class, [
            'ownerRecord' => $this->hin(), 'pageClass' => EditImplementer::class,
        ])->callAction(TestAction::make('create')->table(), data: [
            'country_id' => $this->pakistan()->id, 'well_type_id' => $this->type('solar-well')->id,
            'price' => 1, 'currency' => 'USD', 'valid_from' => '2026-01-01', 'valid_to' => '2026-12-31',
        ]));

        $this->assertSame($before, ImplementerPrice::count(), "{$role->label()} (not a rate manager) added an agreed rate.");
    }

    /** @return array<string, array{UserRole}> */
    public static function nonRateRoles(): array
    {
        return array_filter(self::roles(), fn (array $r) => ! $r[0]->managesRates());
    }

    // =================================================================
    // 3. Deleting things referenced elsewhere
    // =================================================================

    public function test_deleting_a_partner_with_contracts_is_refused_politely(): void
    {
        $project = $this->readyToDrill();
        $partner = $this->hin();

        $e = $this->attempt(fn () => Livewire::test(ListImplementers::class)->callTableBulkAction('delete', [$partner])->assertNotified());

        $this->assertNull($e, 'Deleting a partner with contracts threw '.($e ? get_class($e).': '.$e->getMessage() : ''));
        $this->assertNotNull(Implementer::find($partner->id), 'The partner was deleted although a contract names it.');
        $this->assertSame($partner->id, $project->refresh()->contract->implementer_id);
    }

    public function test_deleting_a_partner_with_only_rates_works(): void
    {
        $partner = Implementer::create(['name' => 'Rates Only', 'is_active' => true]);
        $partner->countries()->attach($this->pakistan()->id, ['is_active' => true]);
        $partner->prices()->create(['country_id' => $this->pakistan()->id, 'well_type_id' => $this->type('solar-well')->id,
            'price' => 10, 'currency' => 'USD', 'valid_from' => '2026-01-01', 'valid_to' => '2026-12-31']);

        Livewire::test(ListImplementers::class)->callTableBulkAction('delete', [$partner]);

        $this->assertNull(Implementer::find($partner->id));
        $this->assertSame(0, ImplementerPrice::where('implementer_id', $partner->id)->count());
    }

    public function test_deleting_a_donation_that_has_projects_is_refused_politely(): void
    {
        $donation = Donation::create(['reference' => 'QA-REF', 'quantity' => 1, 'amount' => 100, 'currency' => 'USD', 'received_at' => now()]);
        $project = $this->project(['donation_id' => $donation->id]);

        $e = $this->attempt(fn () => Livewire::test(ListDonations::class)->callTableBulkAction('delete', [$donation])->assertNotified());

        $this->assertNull($e, 'Deleting a donation with projects threw '.($e ? get_class($e).': '.$e->getMessage() : ''));
        $this->assertNotNull(Donation::find($donation->id));
        $this->assertSame($donation->id, $project->refresh()->donation_id);
    }

    public function test_deleting_a_form_item_used_by_donations_is_refused_politely(): void
    {
        $item = SponsorshipItem::create(['external_name' => 'Used item', 'creates_project' => true, 'is_active' => true]);
        Donation::create(['reference' => 'QA-ITEM', 'sponsorship_item_id' => $item->id, 'quantity' => 1, 'amount' => 1, 'currency' => 'USD', 'received_at' => now()]);

        $e = $this->attempt(fn () => Livewire::test(ListSponsorshipItems::class)->callTableBulkAction('delete', [$item])->assertNotified());

        $this->assertNull($e, 'Deleting a used form item threw '.($e ? get_class($e).': '.$e->getMessage() : ''));
        $this->assertNotNull(SponsorshipItem::find($item->id));
    }

    public function test_deleting_a_project_with_payments_does_not_crash(): void
    {
        $project = $this->readyToDrill();
        app(RecordProjectFunding::class)->handle($project, 50);
        $this->assertSame(1, ProjectPayment::where('project_id', $project->id)->count());

        $e = $this->attempt(fn () => Livewire::test(ListProjects::class)->callTableBulkAction('delete', [$project]));

        $this->assertNull($e, 'Deleting a project with payments threw '.($e ? get_class($e).': '.$e->getMessage() : ''));
    }

    // =================================================================
    // 4. SignContract
    // =================================================================

    public function test_contract_takes_the_agreed_regional_rate(): void
    {
        $project = $this->project(['well_type_id' => $this->type('solar-well')->id, 'region_id' => $this->region('Sindh')->id]);

        $contract = app(SignContract::class)->handle($project, $this->hin());

        $this->assertEquals(817.91, $contract->contracted_price);
        $this->assertNotNull($contract->source_price_id);
        $this->assertEquals(817.91, $project->refresh()->contracted_amount);
    }

    public function test_an_override_beats_the_agreed_rate(): void
    {
        $project = $this->project(['well_type_id' => $this->type('solar-well')->id, 'region_id' => $this->region('Sindh')->id]);

        $contract = app(SignContract::class)->handle($project, $this->hin(), overridePrice: 950);

        $this->assertEquals(950, $contract->contracted_price);
        $this->assertEquals(950, $project->refresh()->contracted_amount);
    }

    public function test_a_region_rate_wins_and_the_whole_country_rate_covers_other_regions(): void
    {
        $solar = $this->type('solar-well');
        $punjab = Region::create(['country_id' => $this->pakistan()->id, 'name' => 'Punjab']);
        $this->hin()->prices()->create(['country_id' => $this->pakistan()->id, 'region_id' => null, 'well_type_id' => $solar->id,
            'price' => 1500, 'currency' => 'USD', 'valid_from' => '2026-01-01', 'valid_to' => '2026-12-31']);

        $sindh = app(SignContract::class)->handle($this->project(['well_type_id' => $solar->id, 'region_id' => $this->region('Sindh')->id]), $this->hin());
        $inPunjab = app(SignContract::class)->handle($this->project(['well_type_id' => $solar->id, 'region_id' => $punjab->id]), $this->hin());
        $noRegion = app(SignContract::class)->handle($this->project(['well_type_id' => $solar->id, 'region_id' => null]), $this->hin());

        $this->assertEquals(817.91, $sindh->contracted_price);
        $this->assertEquals(1500, $inPunjab->contracted_price);
        $this->assertEquals(1500, $noRegion->contracted_price);
    }

    public function test_an_expired_rate_is_not_used(): void
    {
        Carbon::setTestNow('2027-01-15 10:00:00');
        $project = $this->project(['well_type_id' => $this->type('solar-well')->id, 'region_id' => $this->region('Sindh')->id]);

        $this->assertFriendlyRefusal($this->attempt(fn () => app(SignContract::class)->handle($project, $this->hin())), 'Contract on an expired rate');
        $this->assertSame('country_assigned', $project->refresh()->status->getValue());
        $this->assertSame(0, Contract::count());
    }

    public function test_a_rate_is_still_valid_on_its_last_day(): void
    {
        // The Pakistan MoU runs to 31 Dec 2026 inclusive.
        Carbon::setTestNow('2026-12-31 11:00:00');
        $project = $this->project(['well_type_id' => $this->type('solar-well')->id, 'region_id' => $this->region('Sindh')->id]);

        $e = $this->attempt(fn () => app(SignContract::class)->handle($project, $this->hin()));

        $this->assertNull($e, 'Signing on the last day of the agreement was refused: '.($e?->getMessage() ?? ''));
        $this->assertEquals(817.91, $project->refresh()->contracted_amount);
    }

    public function test_a_partner_whose_country_registration_is_inactive_is_refused(): void
    {
        $project = $this->project();
        $this->hin()->countries()->updateExistingPivot($this->pakistan()->id, ['is_active' => false]);

        $this->assertFriendlyRefusal($this->attempt(fn () => app(SignContract::class)->handle($project, $this->hin(), overridePrice: 500)), 'Inactive registration');
        $this->assertSame(0, Contract::count());
    }

    public function test_an_inactive_partner_cannot_be_contracted(): void
    {
        $project = $this->project();
        $this->hin()->forceFill(['is_active' => false])->save();

        $this->assertFriendlyRefusal($this->attempt(fn () => app(SignContract::class)->handle($project, $this->hin(), overridePrice: 500)), 'Inactive partner');
        $this->assertSame(0, Contract::count());
    }

    public function test_signing_twice_is_refused_with_a_friendly_message_and_one_contract_remains(): void
    {
        $project = $this->project();
        app(SignContract::class)->handle($project, $this->hin(), overridePrice: 1000);

        $e = $this->attempt(fn () => app(SignContract::class)->handle($project->refresh(), $this->hin(), overridePrice: 2000));

        $this->assertSame(1, Contract::count());
        $this->assertEquals(1000, $project->refresh()->contracted_amount);
        $this->assertFriendlyRefusal($e, 'Signing a second contract');
    }

    public function test_contracting_a_project_with_no_well_type_does_not_crash(): void
    {
        // Gifts for items that name more than one type arrive with no type.
        $project = $this->project(['well_type_id' => null]);

        $e = $this->attempt(fn () => Livewire::test(ListProjects::class)->callTableAction('signContract', $project, data: [
            'implementer_id' => $this->hin()->id, 'override_price' => 1000,
        ]));

        $this->assertTrue($e === null || $e instanceof InvalidProjectTransition,
            'Contract partner on a project with no well type crashed with '.($e ? get_class($e).': '.$e->getMessage() : ''));
    }

    // =================================================================
    // 5. Stage transitions
    // =================================================================

    public function test_skipping_from_country_assigned_to_construction_is_a_friendly_refusal(): void
    {
        $project = $this->project();

        $e = $this->attempt(fn () => app(AdvanceProjectStage::class)->handle($project, Construction::class));

        $this->assertSame('country_assigned', $project->refresh()->status->getValue());
        $this->assertFriendlyRefusal($e, 'Country assigned -> construction');
    }

    public function test_jumping_from_contracted_to_closed_is_a_friendly_refusal(): void
    {
        $project = $this->readyToDrill();

        $e = $this->attempt(fn () => app(AdvanceProjectStage::class)->handle($project, Closed::class));

        $this->assertSame('contracted', $project->refresh()->status->getValue());
        $this->assertFriendlyRefusal($e, 'Contracted -> closed');
    }

    public function test_starting_execution_twice_is_a_friendly_refusal(): void
    {
        $project = $this->readyToDrill();
        app(StartExecution::class)->handle($project);

        $e = $this->attempt(fn () => app(StartExecution::class)->handle($project->refresh()));

        $this->assertSame(1, $project->statusHistory()->where('to_status', 'drilling')->count());
        $this->assertFriendlyRefusal($e, 'Start execution twice');
    }

    public function test_starting_execution_before_a_contract_is_a_friendly_refusal(): void
    {
        $project = $this->project(['status' => 'donation_received', 'payment_status' => 'fully_funded']);
        $this->settle($project, EngineeringStage::FeasibilityDecision, EngineeringStage::PermitsAndApprovals);

        $e = $this->attempt(fn () => app(StartExecution::class)->handle($project));

        $this->assertSame('donation_received', $project->refresh()->status->getValue());
        $this->assertFriendlyRefusal($e, 'Start execution from donation received');
    }

    public function test_closing_from_construction_is_a_friendly_refusal(): void
    {
        $project = $this->atStatus('construction');
        $this->settle($project, EngineeringStage::TechnicalAcceptance, EngineeringStage::Handover);

        $e = $this->attempt(fn () => app(CloseProject::class)->handle($project));

        $this->assertSame('construction', $project->refresh()->status->getValue());
        $this->assertFriendlyRefusal($e, 'Close from construction');
    }

    public function test_closing_needs_acceptance_and_handover_recorded_then_closes_with_history(): void
    {
        $project = $this->atStatus('inauguration');

        try {
            app(CloseProject::class)->handle($project);
            $this->fail('Expected closing to wait for acceptance and handover.');
        } catch (InvalidProjectTransition $e) {
            $this->assertStringContainsString('Technical Acceptance and Handover', $e->getMessage());
        }

        $this->settle($project, EngineeringStage::TechnicalAcceptance, EngineeringStage::Handover);
        app(CloseProject::class)->handle($project->refresh(), 'Done');

        $this->assertSame('closed', $project->refresh()->status->getValue());
        $this->assertDatabaseHas('project_status_histories', [
            'project_id' => $project->id, 'from_status' => 'inauguration', 'to_status' => 'closed', 'note' => 'Done', 'changed_by' => $this->admin->id,
        ]);
    }

    public function test_cancelling_a_closed_project_is_a_friendly_refusal_and_changes_nothing(): void
    {
        $project = $this->atStatus('closed', ['closed_at' => '2026-01-01']);

        $e = $this->attempt(fn () => app(CancelProject::class)->handle($project, 'Changed our mind'));

        $project->refresh();
        $this->assertSame('closed', $project->status->getValue());
        $this->assertNull($project->cancellation_reason);
        $this->assertSame('2026-01-01', $project->closed_at->toDateString());
        $this->assertFriendlyRefusal($e, 'Cancel a closed project');
    }

    public function test_cancelling_an_already_cancelled_project_is_a_friendly_refusal(): void
    {
        $project = $this->project();
        app(CancelProject::class)->handle($project, 'First');

        $e = $this->attempt(fn () => app(CancelProject::class)->handle($project->refresh(), 'Second'));

        $this->assertSame('First', $project->refresh()->cancellation_reason);
        $this->assertFriendlyRefusal($e, 'Cancel twice');
    }

    public function test_cancel_with_reallocation_records_where_the_funds_went(): void
    {
        $from = $this->readyToDrill();
        $to = $this->project();

        app(CancelProject::class)->handle($from, 'Survey did not recommend drilling', $to);

        $from->refresh();
        $this->assertSame('cancelled', $from->status->getValue());
        $this->assertSame($to->id, $from->reallocated_to_project_id);
        $this->assertSame('Survey did not recommend drilling', $from->cancellation_reason);
        $this->assertNotNull($from->closed_at);
        $this->assertDatabaseHas('project_status_histories', [
            'project_id' => $from->id, 'from_status' => 'contracted', 'to_status' => 'cancelled', 'note' => 'Survey did not recommend drilling',
        ]);
    }

    public function test_funds_cannot_be_reallocated_to_a_cancelled_project(): void
    {
        $dead = $this->project();
        app(CancelProject::class)->handle($dead, 'Gone');
        $from = $this->project();

        $e = $this->attempt(fn () => app(CancelProject::class)->handle($from, 'Moving funds', $dead->refresh()));

        $this->assertNull($from->refresh()->reallocated_to_project_id, 'Funds were reallocated to a project that is itself cancelled.');
        $this->assertFriendlyRefusal($e, 'Reallocate to a cancelled project');
    }

    public function test_inauguration_can_be_sent_back_to_construction_and_back_again(): void
    {
        $project = $this->atStatus('inauguration');

        app(AdvanceProjectStage::class)->handle($project, Construction::class, 'Pump failed handover test');
        $this->assertSame('construction', $project->refresh()->status->getValue());
        $this->assertDatabaseHas('project_status_histories', [
            'project_id' => $project->id, 'from_status' => 'inauguration', 'to_status' => 'construction', 'note' => 'Pump failed handover test',
        ]);

        app(AdvanceProjectStage::class)->handle($project, Inauguration::class);
        $this->assertSame('inauguration', $project->refresh()->status->getValue());
    }

    public function test_the_edit_form_cannot_move_a_gift_project_past_the_state_machine(): void
    {
        $project = $this->project(['status' => 'country_assigned']);
        $this->signInAs(UserRole::Operations);

        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->fillForm(['status' => 'closed'])
            ->call('save');

        $project->refresh();
        $unchanged = $project->status->getValue() === 'country_assigned';
        $audited = $project->statusHistory()->where('to_status', 'closed')->exists();

        $this->assertTrue($unchanged || $audited,
            'Operations moved a gift project from Country Assigned straight to Closed with the Edit form; no transition check and no project_status_histories row.');
    }

    // =================================================================
    // 6. Funding
    // =================================================================

    public function test_payment_status_from_ratio_edge_cases(): void
    {
        $this->assertSame(PaymentStatus::NotFunded, PaymentStatus::fromRatio(0, 1000));
        $this->assertSame(PaymentStatus::NotFunded, PaymentStatus::fromRatio(null, 1000));
        $this->assertSame(PaymentStatus::NotFunded, PaymentStatus::fromRatio(500, null));
        $this->assertSame(PaymentStatus::NotFunded, PaymentStatus::fromRatio(500, 0));
        $this->assertSame(PaymentStatus::NotFunded, PaymentStatus::fromRatio(-10, 1000));
        $this->assertSame(PaymentStatus::PartiallyFunded, PaymentStatus::fromRatio(699.99, 1000));
        $this->assertSame(PaymentStatus::ReadyForExecution, PaymentStatus::fromRatio(700, 1000));
        $this->assertSame(PaymentStatus::FullyFunded, PaymentStatus::fromRatio(1000, 1000));
        $this->assertSame(PaymentStatus::FullyFunded, PaymentStatus::fromRatio(2500, 1000));
    }

    public function test_exactly_seventy_percent_of_an_odd_contract_is_ready_for_execution(): void
    {
        // 717.43 is exactly 70% of 1,024.90, to the cent.
        $this->assertSame(71743, (int) round(102490 * 0.7));

        $this->assertSame(PaymentStatus::ReadyForExecution, PaymentStatus::fromRatio(717.43, 1024.90),
            'Exactly 70% of 1,024.90 is classed as partially funded, so execution is refused.');
    }

    public function test_the_funding_button_rejects_zero_and_negative_amounts(): void
    {
        $project = $this->readyToDrill();

        Livewire::test(ListProjects::class)
            ->callTableAction('recordFunding', $project, data: ['amount' => -50])
            ->assertHasTableActionErrors(['amount']);

        Livewire::test(ListProjects::class)
            ->callTableAction('recordFunding', $project, data: ['amount' => 0])
            ->assertHasTableActionErrors(['amount']);

        $this->assertSame(0, ProjectPayment::count());
        $this->assertEquals(1000, $project->refresh()->amount_received);
    }

    public function test_recording_negative_funding_is_refused_by_the_action_itself(): void
    {
        $project = $this->readyToDrill();

        $this->attempt(fn () => app(RecordProjectFunding::class)->handle($project, -800));

        $project->refresh();
        $this->assertEquals(1000, $project->amount_received, 'RecordProjectFunding accepted -800 and cut the funds received to 200.');
        $this->assertSame(PaymentStatus::FullyFunded, $project->payment_status);
    }

    public function test_the_payments_tab_rejects_a_negative_payment(): void
    {
        $project = $this->readyToDrill();

        $tab = Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => EditProject::class])
            ->callAction(TestAction::make('record')->table(), data: [
                'direction' => ProjectPayment::DIRECTION_IN, 'amount' => -500, 'occurred_at' => '2026-10-01',
            ]);

        $this->assertSame(0, ProjectPayment::count(), 'The Payments tab saved a payment of -500.');
        $tab->assertHasActionErrors(['amount']);
    }

    // =================================================================
    // 7. Engineering
    // =================================================================

    /** @return array<string, array{UserRole, string, bool}> */
    public static function gateApprovals(): array
    {
        return [
            'operations on post-drilling review' => [UserRole::Operations, 'post_drilling_review', false],
            'operations on permits' => [UserRole::Operations, 'permits_and_approvals', true],
            'finance on feasibility' => [UserRole::Finance, 'feasibility_decision', false],
            'programmes on permits' => [UserRole::Programmes, 'permits_and_approvals', false],
            'viewer on feasibility' => [UserRole::Viewer, 'feasibility_decision', false],
            'engineering on feasibility' => [UserRole::Engineering, 'feasibility_decision', true],
        ];
    }

    #[DataProvider('gateApprovals')]
    public function test_gate_approval_follows_the_configured_approvers(UserRole $role, string $gate, bool $allowed): void
    {
        $project = $this->project();
        $stage = $this->stage($project, EngineeringStage::from($gate));
        foreach ($stage->applicableDefinitions()->where('is_required', true) as $definition) {
            app(SubmitStageDeliverable::class)->handle($stage, $definition, links: array_map(
                fn ($i) => "https://drive.example.com/{$definition->id}/{$i}", range(1, $definition->minimum_count)));
        }
        $user = $this->signInAs($role);

        $e = $this->attempt(fn () => app(ApproveEngineeringStage::class)->handle($stage->refresh(), approver: $user));

        if ($allowed) {
            $this->assertNull($e, $e?->getMessage() ?? '');
            $this->assertSame(ProjectEngineeringStage::APPROVED, $stage->refresh()->status);
        } else {
            $this->assertFriendlyRefusal($e, "{$role->label()} approving {$gate}");
            $this->assertStringContainsString('Your role cannot sign off', $e->getMessage());
            $this->assertNotSame(ProjectEngineeringStage::APPROVED, $stage->refresh()->status);
        }
    }

    public function test_a_gate_with_missing_deliverables_cannot_be_approved_even_by_an_administrator(): void
    {
        $stage = $this->stage($this->project(), EngineeringStage::PostDrillingReview);

        $e = $this->attempt(fn () => app(ApproveEngineeringStage::class)->handle($stage));

        $this->assertFriendlyRefusal($e, 'Approve with nothing handed in');
        $this->assertStringContainsString('Post-drilling technical review (0 of 1)', $e->getMessage());
    }

    public function test_a_rejected_stage_can_be_reworked_and_approved(): void
    {
        $project = $this->project();
        $stage = $this->stage($project, EngineeringStage::PostDrillingReview);
        $tab = fn () => Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);

        $tab()->callTableAction('reject', $stage, data: ['rejection_reason' => 'Yield too low'])->assertNotified('Stage rejected');
        $this->assertSame(ProjectEngineeringStage::REJECTED, $stage->refresh()->status);

        // The review and, since 5 November 2026, a photograph.
        foreach (StageDeliverableDefinition::where('stage', 'post_drilling_review')->get() as $definition) {
            $tab()->callTableAction('addDeliverable', $stage, data: [
                'definition_id' => $definition->id, 'source' => 'link', 'links' => "https://drive.example.com/review-v2/{$definition->id}",
            ])->assertHasNoTableActionErrors();
        }
        $tab()->callTableAction('approve', $stage, data: ['note' => 'Fixed'])->assertNotified('Stage approved');

        $this->assertSame(ProjectEngineeringStage::APPROVED, $stage->refresh()->status);
    }

    public function test_a_role_that_cannot_approve_a_gate_cannot_wave_it_through_as_not_applicable(): void
    {
        // Post-drilling review is required for a deep well and only Engineering may sign it.
        $project = $this->project();
        $stage = $this->stage($project, EngineeringStage::PostDrillingReview);
        $this->signInAs(UserRole::Operations);

        $this->attempt(fn () => Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callTableAction('notApplicable', $stage, data: ['note' => 'Skip it']));

        $this->assertNotSame(ProjectEngineeringStage::NOT_APPLICABLE, $stage->refresh()->status,
            'Operations marked the required Post-Drilling Review gate "Not applicable", which opens construction without an engineer.');
        $this->assertContains('Post-Drilling Technical Review', $project->refresh()->outstandingGates(EngineeringStage::gatesBeforeConstruction()));
    }

    /** @return array<string, array{string}> */
    public static function badLinks(): array
    {
        return [
            'plain words' => ['not a link'],
            'javascript' => ['javascript://drive.example.com/%0Aalert(document.cookie)'],
            'local file' => ['file:///etc/passwd'],
            'space inside' => ['https://drive example.com/x'],
        ];
    }

    #[DataProvider('badLinks')]
    public function test_a_deliverable_link_must_be_a_web_link(string $link): void
    {
        $stage = $this->stage($this->project(), EngineeringStage::DrillingAndCompletion);
        $photos = StageDeliverableDefinition::where('name', 'Drilling photographs')->firstOrFail();

        $e = $this->attempt(fn () => app(SubmitStageDeliverable::class)->handle($stage, $photos, links: [$link]));

        $this->assertSame(0, $stage->submissions()->count(), "The link \"{$link}\" was accepted as a deliverable.");
        $this->assertFriendlyRefusal($e, "Link {$link}");
    }

    public function test_a_very_long_link_is_kept_whole(): void
    {
        $stage = $this->stage($this->project(), EngineeringStage::DrillingAndCompletion);
        $log = StageDeliverableDefinition::where('name', 'Drilling log')->firstOrFail();
        $long = 'https://drive.example.com/'.str_repeat('a', 400);

        $this->assertSame(1, app(SubmitStageDeliverable::class)->handle($stage, $log, links: [$long]));

        $this->assertSame($long, $stage->submissions()->first()->metadata['location']);
        $this->assertSame($long, $stage->project->documents()->first()->url);
        $this->assertNotContains('Drilling log (0 of 1)', $stage->refresh()->missingDeliverables());
    }

    public function test_the_same_very_long_link_counts_once(): void
    {
        $stage = $this->stage($this->project(), EngineeringStage::DrillingAndCompletion);
        $photos = StageDeliverableDefinition::where('name', 'Drilling photographs')->firstOrFail();
        $long = 'https://drive.example.com/folders/'.str_repeat('b', 300);

        app(SubmitStageDeliverable::class)->handle($stage, $photos, links: [$long]);
        $this->attempt(fn () => app(SubmitStageDeliverable::class)->handle($stage, $photos, links: [$long]));
        $this->attempt(fn () => app(SubmitStageDeliverable::class)->handle($stage, $photos, links: [$long]));

        $this->assertSame(1, $stage->submissions()->count(),
            'One link over 255 characters handed in three times counted as three drilling photographs.');
    }

    // =================================================================
    // 8. Imports
    // =================================================================

    private function historicalRow(array $overrides = []): array
    {
        return array_merge([
            'project_id' => 'HIST-QA-1', 'country' => 'Pakistan', 'well_type' => 'Solar Well', 'partner' => 'Help In Need',
            'status' => 'closed', 'contracted_amount' => '1,000', 'amount_received' => '1000',
            'completed_at' => '2024-03-01', 'closed_at' => '2024-03-02',
        ], $overrides);
    }

    public function test_a_historical_dry_run_writes_nothing(): void
    {
        $projects = Project::count();

        $result = app(ImportHistoricalProjects::class)->handle(
            [$this->historicalRow()],
            payments: [['project_id' => 'HIST-QA-1', 'amount' => '500', 'direction' => 'in']],
            engineering: [['project_id' => 'HIST-QA-1', 'stage' => 'Handover', 'status' => 'approved']],
            documents: [['project_id' => 'HIST-QA-1', 'url' => 'https://drive.example.com/x']],
            dryRun: true,
        );

        $this->assertSame([], $result['errors']);
        $this->assertSame($projects, Project::count());
        $this->assertSame(0, ProjectPayment::count());
        $this->assertSame(0, ProjectEngineeringStage::count());
        $this->assertDatabaseCount('project_documents', 0);
    }

    public function test_the_historical_workbook_dry_run_writes_nothing(): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('Projects')->fromArray([
            ['Project ID', 'Country', 'Project type', 'Partner', 'Stage', 'Cost (USD)', 'Funds received (USD)'],
            ['HIST-QA-1', 'Pakistan', 'Solar Well', 'Help In Need', 'closed', '1000', '1000'],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'hist').'.xlsx';
        (new Xlsx($book))->save($path);

        try {
            $result = app(ProcessHistoricalImport::class)->handle($path, dryRun: true);
        } finally {
            @unlink($path);
        }

        $this->assertSame([], $result['errors']);
        $this->assertFalse(Project::where('project_id', 'HIST-QA-1')->exists());
    }

    public function test_a_duplicate_project_id_in_one_file_saves_nothing(): void
    {
        $result = app(ImportHistoricalProjects::class)->handle([$this->historicalRow(), $this->historicalRow()]);

        $this->assertSame(['Projects row 3: HIST-QA-1 already exists.'], $result['errors']);
        $this->assertFalse(Project::where('project_id', 'HIST-QA-1')->exists());
    }

    public function test_a_project_id_already_in_the_system_is_refused(): void
    {
        $existing = $this->project();

        $result = app(ImportHistoricalProjects::class)->handle([$this->historicalRow(['project_id' => $existing->project_id])]);

        $this->assertSame(["Projects row 2: {$existing->project_id} already exists."], $result['errors']);
        $this->assertSame(1, Project::where('project_id', $existing->project_id)->count());
    }

    public function test_an_unknown_stage_in_the_workbook_is_reported_by_row(): void
    {
        $result = app(ImportHistoricalProjects::class)->handle([$this->historicalRow(['status' => 'finished'])]);

        $this->assertSame(0, Project::where('project_id', 'HIST-QA-1')->count());
        $this->assertNotEmpty($result['errors']);
        $this->assertStringContainsString('row 2', $result['errors'][0], 'Error was: '.$result['errors'][0]);
    }

    public function test_a_cost_that_is_not_a_number_is_reported(): void
    {
        $result = app(ImportHistoricalProjects::class)->handle([$this->historicalRow(['contracted_amount' => 'twelve hundred'])]);

        $this->assertNotSame([], $result['errors'],
            'A cost of "twelve hundred" was imported silently as '.var_export(Project::where('project_id', 'HIST-QA-1')->value('contracted_amount'), true).'.');
    }

    public function test_payments_for_an_unknown_project_are_reported(): void
    {
        $result = app(ImportHistoricalProjects::class)->handle(
            [$this->historicalRow()],
            payments: [['project_id' => 'NOPE-1', 'amount' => '10']],
        );

        $this->assertSame(['Payments row 2: no project with ID NOPE-1.'], $result['errors']);
        $this->assertSame(0, Project::where('project_id', 'HIST-QA-1')->count());
    }

    private function crsRow(array $overrides = []): array
    {
        return array_merge([
            'Program Code' => 'P-IH-WSH-2025-00900', 'Program Name' => 'QA wells', 'Start Date' => '01/02/2025',
            'End Date' => '01/06/2025', 'Country' => 'Pakistan', 'Partner' => 'Help In Need', 'Status' => 'Completed',
            'Donor Cost' => '$1,000.00', 'Award Amount' => '$1,000.00', 'Child Category' => 'Well', 'Wells' => '1',
        ], $overrides);
    }

    public function test_a_crs_code_that_clashes_with_a_live_project_saves_nothing(): void
    {
        $live = $this->project(['project_id' => 'P-IH-WSH-2025-00900']);

        $result = app(ImportCrsWellProjects::class)->handle([
            $this->crsRow(['Program Code' => 'P-IH-WSH-2025-00901', 'Partner' => 'Brand New Partner']),
            $this->crsRow(),
        ], dryRun: false);

        $this->assertSame(0, $result['imported']);
        $this->assertNotEmpty($result['errors']);
        $this->assertStringContainsString('P-IH-WSH-2025-00900 already exists', $result['errors'][0]);
        $this->assertSame(1, Project::where('project_id', 'P-IH-WSH-2025-00900')->count());
        $this->assertFalse(Project::where('project_id', 'P-IH-WSH-2025-00901')->exists());
        $this->assertFalse(Implementer::where('name', 'Brand New Partner')->exists());
        $this->assertSame('gift', $live->refresh()->entry_source);
    }

    public function test_crs_malformed_rows_are_reported_and_nothing_is_saved(): void
    {
        $result = app(ImportCrsWellProjects::class)->handle([
            $this->crsRow(['Program Code' => '-']),
            $this->crsRow(['Program Code' => 'P-IH-WSH-2025-00902', 'Status' => 'Exploded']),
            $this->crsRow(['Program Code' => 'P-IH-WSH-2025-00903']),
        ], dryRun: false);

        $this->assertSame([
            'Row 2: no Program Code.',
            'Row 3 (P-IH-WSH-2025-00902): status not recognised: Exploded',
        ], $result['errors']);
        $this->assertSame(0, Project::where('entry_source', 'imported')->count());
    }

    public function test_crs_a_wells_count_that_is_not_a_number_is_reported(): void
    {
        $result = app(ImportCrsWellProjects::class)->handle([$this->crsRow(['Wells' => 'three'])], dryRun: true);

        $this->assertNotSame([], $result['errors'], 'Wells = "three" was read as 1 well without a warning.');
    }

    public function test_crs_the_same_code_twice_in_one_file_is_imported_once(): void
    {
        $result = app(ImportCrsWellProjects::class)->handle([$this->crsRow(), $this->crsRow()], dryRun: false);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(['Row 3 (P-IH-WSH-2025-00900): already imported.'], $result['skipped']);
        $this->assertSame(1, Project::where('project_id', 'P-IH-WSH-2025-00900')->count());
    }

    // =================================================================
    // 9. Waiting list
    // =================================================================

    public function test_the_waiting_list_picks_the_best_eligible_entry_for_the_type(): void
    {
        $deep = $this->type('deep-water-well');
        $solar = $this->type('solar-well');
        $c = fn (string $iso) => Country::where('iso_code', $iso)->value('id');
        $eligible = ['is_active' => true, 'is_ready' => true, 'has_approved_implementer' => true];

        WaitingListEntry::create(['country_id' => $c('GH'), 'priority' => 0, 'urgency' => 10, 'is_active' => false] + $eligible);
        WaitingListEntry::create(['country_id' => $c('BJ'), 'priority' => 1, 'urgency' => 10, 'is_ready' => false] + $eligible);
        WaitingListEntry::create(['country_id' => $c('NG'), 'priority' => 1, 'well_type_id' => $deep->id] + $eligible);
        WaitingListEntry::create(['country_id' => $c('ML'), 'priority' => 2, 'urgency' => 3] + $eligible);
        WaitingListEntry::create(['country_id' => $c('SN'), 'priority' => 2, 'urgency' => 9, 'well_type_id' => $solar->id] + $eligible);
        WaitingListEntry::create(['country_id' => $c('TG'), 'priority' => 2, 'urgency' => null] + $eligible);

        $solarProject = $this->project(['status' => 'donation_received', 'country_id' => null, 'well_type_id' => $solar->id]);
        app(AssignCountry::class)->fromWaitingList($solarProject);

        $solarProject->refresh();
        $this->assertSame('SN', $solarProject->country->iso_code);
        $this->assertSame(AssignCountry::WAITING_LIST, $solarProject->country_assignment_method);
        $this->assertDatabaseHas('project_status_histories', [
            'project_id' => $solarProject->id, 'to_status' => 'country_assigned', 'note' => 'Assigned from waiting list (priority 2).',
        ]);

        $deepProject = $this->project(['status' => 'donation_received', 'country_id' => null, 'well_type_id' => $deep->id]);
        app(AssignCountry::class)->fromWaitingList($deepProject);
        $this->assertSame('NG', $deepProject->refresh()->country->iso_code);
    }

    public function test_the_waiting_list_leaves_the_project_alone_when_nothing_is_eligible(): void
    {
        WaitingListEntry::create(['country_id' => $this->pakistan()->id, 'priority' => 1, 'is_active' => true, 'is_ready' => true, 'has_approved_implementer' => false]);
        $project = $this->project(['status' => 'donation_received', 'country_id' => null]);

        $this->assertNull(app(AssignCountry::class)->fromWaitingList($project));

        $project->refresh();
        $this->assertSame('donation_received', $project->status->getValue());
        $this->assertNull($project->country_id);
        $this->assertSame(0, $project->statusHistory()->count());
    }

    // =================================================================
    // 12. Found by the full-system test of 11 November 2026
    // =================================================================

    public function test_operations_cannot_waive_or_reject_what_only_engineering_may_record(): void
    {
        $project = $this->atStatus('inauguration');
        $acceptance = $this->stage($project, EngineeringStage::TechnicalAcceptance);
        $feasibility = $this->stage($project, EngineeringStage::FeasibilityDecision);
        $tab = fn () => Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);

        $this->signInAs(UserRole::Operations);
        $tab()->assertTableActionHidden('notApplicable', $acceptance)
            ->assertTableActionHidden('reject', $acceptance)
            ->assertTableActionHidden('reject', $feasibility);

        $this->signInAs(UserRole::Engineering);
        $tab()->assertTableActionVisible('notApplicable', $acceptance)
            ->assertTableActionVisible('reject', $feasibility);
    }

    public function test_finance_adds_a_payment_from_the_project_page(): void
    {
        $project = $this->readyToDrill();
        $tab = fn () => Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);

        $this->signInAs(UserRole::Finance);
        $tab()->callAction(TestAction::make('record')->table(), data: [
            'direction' => ProjectPayment::DIRECTION_IN, 'amount' => 250, 'occurred_at' => '2026-10-01',
        ])->assertHasNoActionErrors();
        $this->assertSame(1, ProjectPayment::count(), 'Finance could not add a payment from the project page.');

        $this->signInAs(UserRole::Viewer);
        $tab()->assertActionHidden(TestAction::make('record')->table());
    }

    public function test_the_other_tabs_take_new_rows_on_the_project_page_but_not_from_a_viewer(): void
    {
        $project = $this->readyToDrill();

        // Donor Care rather than Finance for documents: since 28 November
        // Finance reviews a project's documents without filing them.
        foreach ([[TechnicalChangesRelationManager::class, UserRole::Engineering], [DocumentsRelationManager::class, UserRole::DonorCare]] as [$manager, $role]) {
            $tab = fn () => Livewire::test($manager, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);

            $this->signInAs($role);
            $tab()->assertActionVisible(TestAction::make('create')->table());

            $this->signInAs(UserRole::Viewer);
            $tab()->assertActionHidden(TestAction::make('create')->table());
        }
    }

    public function test_rejected_evidence_no_longer_counts_towards_approval(): void
    {
        $project = $this->project();
        $stage = $this->stage($project, EngineeringStage::PostDrillingReview);
        $handIn = function (string $version) use ($stage): void {
            foreach ($stage->applicableDefinitions()->where('is_required', true) as $definition) {
                app(SubmitStageDeliverable::class)->handle($stage->refresh(), $definition, links: array_map(
                    fn ($i) => "https://drive.example.com/{$version}/{$definition->id}/{$i}", range(1, $definition->minimum_count)));
            }
        };

        $handIn('v1');
        Livewire::test(EngineeringStagesRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callTableAction('reject', $stage, data: ['rejection_reason' => 'Wrong well']);

        $e = $this->attempt(fn () => app(ApproveEngineeringStage::class)->handle($stage->refresh()));
        $this->assertFriendlyRefusal($e, 'Approve straight after rejecting the evidence');
        $this->assertSame(ProjectEngineeringStage::REJECTED, $stage->refresh()->status);

        // New evidence puts it back in hand, and then it can be signed.
        $handIn('v2');
        $this->assertSame(ProjectEngineeringStage::IN_PROGRESS, $stage->refresh()->status);
        app(ApproveEngineeringStage::class)->handle($stage->refresh());
        $this->assertSame(ProjectEngineeringStage::APPROVED, $stage->refresh()->status);
    }

    public function test_a_stage_already_signed_cannot_be_signed_again(): void
    {
        $project = $this->project();
        $stage = $this->stage($project, EngineeringStage::PostDrillingReview);
        $stage->forceFill(['status' => ProjectEngineeringStage::NOT_APPLICABLE])->save();

        $e = $this->attempt(fn () => app(ApproveEngineeringStage::class)->handle($stage->refresh()));

        $this->assertFriendlyRefusal($e, 'Approve a waived stage');
        $this->assertSame(ProjectEngineeringStage::NOT_APPLICABLE, $stage->refresh()->status);
    }

    public function test_a_stage_move_is_refused_when_someone_else_moved_the_well_first(): void
    {
        $project = $this->readyToDrill();
        $stale = Project::findOrFail($project->id);

        app(CancelProject::class)->handle($project, 'Site flooded');

        $e = $this->attempt(fn () => app(StartExecution::class)->handle($stale));

        $this->assertFriendlyRefusal($e, 'Start drilling on a well cancelled a moment ago');
        $this->assertSame('cancelled', $project->refresh()->status->getValue());
    }

    public function test_create_projects_places_the_well_when_the_item_names_one_country(): void
    {
        $item = SponsorshipItem::where('external_name', 'Borehole Well (Yemen)')->firstOrFail();
        $donation = Donation::create([
            'reference' => 'DON-QA-ONE', 'sponsorship_item_id' => $item->id,
            'quantity' => 1, 'amount' => 25000, 'currency' => 'USD', 'received_at' => now(),
        ]);

        $project = app(CreateProjectsFromDonation::class)->handle($donation)->sole();

        $this->assertSame($item->countries()->sole()->id, $project->country_id);
        $this->assertSame('country_assigned', $project->status->getValue());
    }

    public function test_a_gift_is_never_shared_out_for_more_than_it_gave(): void
    {
        $item = SponsorshipItem::where('creates_project', true)->firstOrFail();
        $donation = Donation::create([
            'reference' => 'DON-QA-SPLIT', 'sponsorship_item_id' => $item->id,
            'quantity' => 3, 'amount' => 1000, 'currency' => 'USD', 'received_at' => now(),
        ]);

        app(CreateProjectsFromDonation::class)->handle($donation);
        $this->assertEquals(1000.00, round((float) Project::where('donation_id', $donation->id)->sum('amount_received'), 2),
            'Three wells from 1,000 did not add up to 1,000.');

        // The quantity is raised afterwards and the button pressed again.
        $donation->forceFill(['quantity' => 4])->save();
        app(CreateProjectsFromDonation::class)->handle($donation->refresh());

        $this->assertSame(4, Project::where('donation_id', $donation->id)->count());
        $this->assertEquals(1000.00, round((float) Project::where('donation_id', $donation->id)->sum('amount_received'), 2),
            'A fourth well took a share of money the first three already held.');
    }

    public function test_a_gift_that_failed_is_tried_again_when_virtuous_sends_it_back(): void
    {
        config(['services.virtuous.webhook_secret' => null]);
        $failed = VirtuousWebhookEvent::create([
            'event_id' => 'evt-qa-1', 'event_type' => 'Gift.Created', 'payload' => ['eventId' => 'evt-qa-1'],
            'signature_valid' => true, 'processing_status' => VirtuousWebhookEvent::FAILED, 'received_at' => now(),
        ]);
        Bus::fake();

        $this->postJson('/api/webhooks/virtuous', ['eventId' => 'evt-qa-1', 'eventType' => 'Gift.Created'])
            ->assertOk()->assertJson(['status' => 'retrying']);
        Bus::assertDispatched(ProcessVirtuousGift::class, fn (ProcessVirtuousGift $job): bool => $job->event->is($failed));

        // One that went through is still only a duplicate.
        $failed->forceFill(['processing_status' => VirtuousWebhookEvent::PROCESSED])->save();
        $this->postJson('/api/webhooks/virtuous', ['eventId' => 'evt-qa-1', 'eventType' => 'Gift.Created'])
            ->assertOk()->assertJson(['status' => 'duplicate ignored']);
        $this->assertSame(1, VirtuousWebhookEvent::count());
    }

    public function test_an_unsigned_gift_is_refused_on_a_staging_site_with_no_secret(): void
    {
        config(['services.virtuous.webhook_secret' => null]);
        $this->app['env'] = 'staging';

        $this->postJson('/api/webhooks/virtuous', ['eventId' => 'evt-qa-2', 'eventType' => 'Gift.Created'])
            ->assertStatus(401);

        $this->assertSame(0, Donation::count());
    }
}
