<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Pages;

use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Support\DonationForm;
use App\Domain\Donation\Support\TestGift;
use App\Domain\Integration\Models\VirtuousWebhookEvent;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Enums\UserRole;
use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Resources\Donations\Widgets\DonorCareRoleStrip;
use App\Jobs\ProcessVirtuousGift;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Throwable;

class ListDonations extends ListRecords
{
    protected static string $resource = DonationResource::class;

    /** Donor Care's strip across the top (the client's design, Screen 01). */
    protected function getHeaderWidgets(): array
    {
        return [DonorCareRoleStrip::class];
    }

    public function getSubheading(): ?string
    {
        return auth()->user()?->role === UserRole::DonorCare
            ? 'Manage donor communication and follow up on donation-related updates.'
            : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            // Kept in a menu: a solid red "Remove" beside "New donation" was
            // one wrong click from deleting records.
            ActionGroup::make([
                $this->testDonation(),
                $this->removeTestDonations(),
            ])
                ->label('Testing')
                ->icon('heroicon-o-beaker')
                ->button()
                ->color('gray')
                // Opens rightwards from the left-hand toolbar, clear of the sidebar.
                ->dropdownPlacement('bottom-start')
                ->visible(fn (): bool => self::testToolsEnabled()),
            CreateAction::make()->label('New Donation'),
        ];
    }

    private static function testToolsEnabled(): bool
    {
        return (bool) config('wms.test_tools')
            && (Auth::user()?->role?->managesProjects() ?? false);
    }

    /**
     * A pretend Virtuous gift, so the flow from gift to closed well can be
     * shown without waiting for a real donor. It is processed exactly as a
     * real gift is, but never reaches the CRM.
     */
    private function testDonation(): Action
    {
        return Action::make('testDonation')
            ->label('Test Donation')
            ->icon('heroicon-o-beaker')
            ->color('gray')
            ->visible(fn (): bool => self::testToolsEnabled())
            ->modalHeading('Send a Test Donation')
            ->modalDescription('The same questions as the two water forms on baitulmaal.org/donate. It arrives as a real gift would: the donation is recorded, its projects open and the team is notified. Nothing is sent to Virtuous. Remove it afterwards with "Remove Test Donations".')
            ->modalSubmitActionLabel('Send')
            ->schema([
                Radio::make('form')
                    ->label('Which form did the donor use?')
                    ->options([
                        DonationForm::WATER => 'Water Sponsorship Form',
                        DonationForm::CAUSE => 'Support a Cause: '.DonationForm::WATER_FUND,
                    ])
                    ->descriptions([
                        DonationForm::WATER => 'Sponsors a named item, such as a well.',
                        DonationForm::CAUSE => 'A general gift for water, of any amount. It does not open a well.',
                    ])
                    ->default(DonationForm::WATER)
                    ->live()
                    ->required(),

                Group::make([
                    Select::make('group')
                        ->label('Select Sponsorship Group')
                        ->options(fn (): array => self::sponsorshipGroups())
                        ->default(fn (): string => DonationForm::groupOf(TestGift::defaultItem()?->external_name))
                        ->live()
                        ->afterStateUpdated(function (callable $set): void {
                            $set('item', null);
                            $set('amount', null);
                        })
                        ->required(),
                    Select::make('item')
                        ->label('Select Sponsorship Item')
                        ->options(fn (callable $get): array => self::itemsIn($get('group')))
                        ->default(fn () => TestGift::defaultItem()?->getKey())
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(fn (callable $get, callable $set) => $set('amount', self::formTotal($get('item'), $get('quantity'))))
                        ->helperText(fn (callable $get): ?string => ($price = SponsorshipItem::find($get('item'))?->donor_price) !== null
                            ? '$'.number_format((float) $price, 2).' on the form.' : null)
                        ->required(),
                    TextInput::make('quantity')
                        ->label('Quantity')
                        ->helperText('For a well, each one becomes its own project.')
                        ->integer()->minValue(1)->maxValue(10)->default(1)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (callable $get, callable $set) => $set('amount', self::formTotal($get('item'), $get('quantity'))))
                        ->required(),
                    TextInput::make('amount')
                        ->label('Total Paid')
                        ->helperText('Left empty, it is the form\'s price times the quantity. The form\'s prices are in USD, so for another currency enter what the donor paid.')
                        ->numeric()->minValue(0.01),
                ])->visible(fn (callable $get): bool => $get('form') !== DonationForm::CAUSE),

                Group::make([
                    ToggleButtons::make('frequency')
                        ->label('How Often')
                        ->options(['once' => 'Once', 'monthly' => 'Repeats Every Month', 'yearly' => 'Repeats Every Year'])
                        ->inline()
                        ->default('once')
                        ->live()
                        ->afterStateUpdated(fn (?string $state, callable $set) => $set('cause_amount', (string) DonationForm::CAUSE_AMOUNTS[$state ?? 'once']['default']))
                        ->required(),
                    ToggleButtons::make('cause_amount')
                        ->label('Amount')
                        ->options(fn (callable $get): array => collect(DonationForm::CAUSE_AMOUNTS[$get('frequency') ?? 'once']['amounts'])
                            ->mapWithKeys(fn (int $amount): array => [(string) $amount => '$'.number_format($amount)])
                            ->put('other', 'Other amount')
                            ->all())
                        ->inline()
                        ->default('250')
                        ->live()
                        ->required(),
                    TextInput::make('other_amount')
                        ->label('Other Amount')
                        ->numeric()->minValue(0.01)
                        ->visible(fn (callable $get): bool => $get('cause_amount') === 'other')
                        ->required(fn (callable $get): bool => $get('cause_amount') === 'other'),
                    Select::make('fund')
                        ->label('Fund')
                        ->options([DonationForm::WATER_FUND => DonationForm::WATER_FUND])
                        ->default(DonationForm::WATER_FUND)
                        ->disabled(),
                ])->visible(fn (callable $get): bool => $get('form') === DonationForm::CAUSE),

                Select::make('currency')
                    ->label('Currency')
                    ->options(array_combine(DonationForm::CURRENCIES, DonationForm::CURRENCIES))
                    ->default('USD')
                    ->required(),

                Section::make('For the Test Only')
                    ->description('Not on the donation forms.')
                    ->schema([
                        TextInput::make('donor')
                            ->label('Donor Name')
                            ->helperText('Saved as "DEMO - name", so test donations are easy to tell apart.')
                            ->default('Test Donor')->maxLength(100)->required(),
                        TextInput::make('dedication')
                            ->label('Dedication on the Plaque')
                            ->default('In memory of a loved one')->maxLength(255),
                        // Both routes can be tried: a well placed at once, or one
                        // that waits for Choose location / Send choose location.
                        Radio::make('placed')
                            ->label('Did the donor choose a country?')
                            ->options([
                                'yes' => 'Yes, the Donor Chose a Country',
                                'no' => 'No Country Chosen',
                            ])
                            ->descriptions([
                                'no' => 'The project waits for Choose location or Send choose location.',
                            ])
                            ->default('no')
                            ->live()
                            ->visible(fn (callable $get): bool => $get('form') !== DonationForm::CAUSE)
                            ->required(),
                        Select::make('country_id')
                            ->label('Country the Donor Chose')
                            ->options(fn (): array => Country::where('is_active', true)
                                ->whereHas('implementers', fn ($q) => $q->where('implementers.is_active', true)
                                    ->where('country_implementer.is_active', true))
                                ->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->visible(fn (callable $get): bool => $get('form') !== DonationForm::CAUSE && $get('placed') === 'yes')
                            ->required(fn (callable $get): bool => $get('form') !== DonationForm::CAUSE && $get('placed') === 'yes'),
                    ]),
            ])
            ->action(function (array $data): void {
                $isCause = ($data['form'] ?? DonationForm::WATER) === DonationForm::CAUSE;

                $payload = TestGift::payload(
                    $isCause
                        ? SponsorshipItem::where('external_name', DonationForm::WATER_FUND)->firstOrFail()
                        : SponsorshipItem::findOrFail($data['item']),
                    $isCause ? 1 : (int) $data['quantity'],
                    $data['donor'],
                    $data['dedication'] ?? null,
                    amount: $isCause
                        ? (float) (($data['cause_amount'] ?? null) === 'other' ? $data['other_amount'] : $data['cause_amount'])
                        : (filled($data['amount'] ?? null) ? (float) $data['amount'] : null),
                    country: ! $isCause && ($data['placed'] ?? 'no') === 'yes' && filled($data['country_id'] ?? null)
                        ? Country::find($data['country_id']) : null,
                    currency: $data['currency'] ?? 'USD',
                    recurring: $isCause && ($data['frequency'] ?? 'once') !== 'once',
                    unplaced: ! $isCause && ($data['placed'] ?? 'no') === 'no',
                );

                $event = VirtuousWebhookEvent::create([
                    'event_id' => $payload['eventId'],
                    'event_type' => $payload['eventType'],
                    'payload' => $payload,
                    'signature_valid' => true,
                    'received_at' => now(),
                ]);

                // Handled on the spot: no queue worker is needed to see it.
                ProcessVirtuousGift::dispatchSync($event);

                $donation = Donation::where('donor_name', $payload['contactName'])->latest('id')->first();
                $projects = Project::where('donation_id', $donation?->getKey())->get(['project_id', 'country_id']);
                $placed = $projects->isNotEmpty() && $projects->every(fn (Project $p): bool => $p->country_id !== null);

                Notification::make()->success()
                    ->title('Test Donation Received')
                    ->body(($donation?->reference ?? '').match (true) {
                        $projects->isEmpty() => ' is recorded only: this gift does not open a well.',
                        $placed => ' opened '.$projects->pluck('project_id')->implode(', ').', already placed in '.$projects->first()->country?->name.'.',
                        default => ' opened '.$projects->pluck('project_id')->implode(', ').'. Open the project and use Choose location or Send choose location.',
                    })
                    ->send();
            });
    }

    /** @return array<string, string> The form's groups, and any items the team added beyond them. */
    private static function sponsorshipGroups(): array
    {
        $groups = array_keys(DonationForm::GROUPS);

        if (self::catalogue()->whereNotIn('external_name', DonationForm::allItems())->exists()) {
            $groups[] = DonationForm::OTHER_GROUP;
        }

        return array_combine($groups, $groups);
    }

    /** @return array<int, string> In the form's own order, not the alphabet's. */
    private static function itemsIn(?string $group): array
    {
        $names = DonationForm::GROUPS[$group] ?? null;

        if ($names === null) {
            return $group === DonationForm::OTHER_GROUP
                ? self::catalogue()->whereNotIn('external_name', DonationForm::allItems())
                    ->orderBy('external_name')->pluck('external_name', 'id')->all()
                : [];
        }

        return self::catalogue()->whereIn('external_name', $names)->get(['id', 'external_name'])
            ->sortBy(fn (SponsorshipItem $item): int|false => array_search($item->external_name, $names, true))
            ->pluck('external_name', 'id')
            ->all();
    }

    /** The gift items: the Water Access fund is offered through its own form. */
    private static function catalogue(): Builder
    {
        return SponsorshipItem::where('is_active', true)->where('external_name', '!=', DonationForm::WATER_FUND);
    }

    private static function formTotal(mixed $item, mixed $quantity): ?float
    {
        $price = filled($item) ? SponsorshipItem::find($item)?->donor_price : null;

        return $price !== null ? round((float) $price * max(1, (int) $quantity), 2) : null;
    }

    private function removeTestDonations(): Action
    {
        return Action::make('removeTestDonations')
            ->label('Remove Test Donations')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->visible(fn (): bool => self::testToolsEnabled()
                && TestGift::donations()->exists())
            ->requiresConfirmation()
            ->modalHeading('Remove all test donations?')
            ->modalDescription(function (): string {
                $count = TestGift::donations()->count();

                return "Deletes {$count} test donation(s) (donor starting with \"DEMO -\"), the projects they opened, with their contracts, engineering, documents and payments, and their TEST notifications. Real donations are not touched; a test project that real records point at is kept and listed.";
            })
            ->modalSubmitActionLabel('Remove')
            ->action(function (): void {
                // A failure here must reach the person as a message, not
                // an error page, and must leave everything as it was (the
                // removal runs in one transaction).
                try {
                    $result = TestGift::remove();
                } catch (Throwable $e) {
                    report($e);

                    Notification::make()->danger()
                        ->title('Test Donations Could Not Be Removed')
                        ->body('Nothing was deleted. '.$e->getMessage())
                        ->persistent()
                        ->send();

                    return;
                }

                $notification = Notification::make()->success()
                    ->title("Removed {$result['donations']} test donation(s)")
                    ->body("{$result['projects']} project(s) and {$result['notifications']} notification(s) removed.");

                if ($result['skipped_projects'] !== []) {
                    $notification->warning()->persistent()->body(
                        "{$result['projects']} project(s) removed. Kept {$result['skipped_donations']} test donation(s) because real records point at their projects: "
                        .implode(', ', $result['skipped_projects']).'.'
                    );
                }

                $notification->send();
            });
    }
}
