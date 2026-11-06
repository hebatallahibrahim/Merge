<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Pages;

use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Support\TestGift;
use App\Domain\Integration\Models\VirtuousWebhookEvent;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Sponsorship\Models\SponsorshipItem;
use App\Filament\Resources\Donations\DonationResource;
use App\Jobs\ProcessVirtuousGift;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;
use Throwable;

class ListDonations extends ListRecords
{
    protected static string $resource = DonationResource::class;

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
                ->visible(fn (): bool => self::testToolsEnabled()),
            CreateAction::make()->label('New donation'),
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
            ->label('Test donation')
            ->icon('heroicon-o-beaker')
            ->color('gray')
            ->visible(fn (): bool => self::testToolsEnabled())
            ->modalHeading('Send a test donation')
            ->modalDescription('Arrives as if Virtuous had sent it: the donation is recorded, its projects open and the team is notified. Nothing is sent to Virtuous. Remove it afterwards with "Remove test donations".')
            ->modalSubmitActionLabel('Send')
            ->schema([
                Select::make('item')
                    ->label('What the donor chose')
                    ->options(fn (): array => SponsorshipItem::where('is_active', true)
                        ->where('creates_project', true)
                        ->orderBy('external_name')
                        ->pluck('external_name', 'id')
                        ->all())
                    ->default(fn () => TestGift::defaultItem()?->getKey())
                    ->searchable()
                    ->required(),
                TextInput::make('quantity')
                    ->label('Number of wells')
                    ->helperText('Each well becomes its own project.')
                    ->integer()->minValue(1)->maxValue(10)->default(1)->required(),
                TextInput::make('donor')
                    ->label('Donor name')
                    ->helperText('Saved as "DEMO - name", so test donations are easy to tell apart.')
                    ->default('Test Donor')->maxLength(100)->required(),
                TextInput::make('dedication')
                    ->label('Dedication on the plaque')
                    ->default('In memory of a loved one')->maxLength(255),
                // Both routes can be tried: a well placed at once, or one
                // that waits for Choose location / Send choose location.
                Radio::make('placed')
                    ->label('Did the donor choose a country?')
                    ->options([
                        'yes' => 'Yes, the donor chose a country',
                        'no' => 'No country chosen',
                    ])
                    ->descriptions([
                        'no' => 'The project waits for Choose location or Send choose location.',
                    ])
                    ->default('no')
                    ->live()
                    ->required(),
                Select::make('country_id')
                    ->label('Country the donor chose')
                    ->options(fn (): array => Country::where('is_active', true)
                        ->whereHas('implementers', fn ($q) => $q->where('implementers.is_active', true)
                            ->where('country_implementer.is_active', true))
                        ->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->visible(fn (callable $get): bool => $get('placed') === 'yes')
                    ->required(fn (callable $get): bool => $get('placed') === 'yes'),
            ])
            ->action(function (array $data): void {
                $payload = TestGift::payload(
                    SponsorshipItem::findOrFail($data['item']),
                    (int) $data['quantity'],
                    $data['donor'],
                    $data['dedication'] ?? null,
                    country: ($data['placed'] ?? 'no') === 'yes' && filled($data['country_id'] ?? null)
                        ? Country::find($data['country_id']) : null,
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
                    ->title('Test donation received')
                    ->body(($donation?->reference ?? '').' opened '.($projects->pluck('project_id')->implode(', ') ?: 'no project')
                        .($placed
                            ? ', already placed in '.$projects->first()->country?->name.'.'
                            : '. Open the project and use Choose location or Send choose location.'))
                    ->send();
            });
    }

    private function removeTestDonations(): Action
    {
        return Action::make('removeTestDonations')
            ->label('Remove test donations')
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
                        ->title('Test donations could not be removed')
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
