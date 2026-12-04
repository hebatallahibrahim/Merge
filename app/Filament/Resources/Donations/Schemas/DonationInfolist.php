<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Schemas;

use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\ProjectState;
use App\Domain\Project\Support\WorkStatus;
use App\Filament\Resources\Donations\Pages\ViewDonation;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Support\DonorEmail;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Livewire\Livewire;

/**
 * The donation page as the client drew it (Donor Care design, 28
 * November 2026, Screen 02): a summary bar, then the gift, the donor and
 * the communication with its next follow-up side by side, and the wells
 * underneath. The page's tabs (Project, Communication, Documents) are the
 * relation managers.
 *
 * Read only; the record is changed with Edit.
 */
class DonationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            self::summary(),

            Section::make('Donation Information')
                ->icon('heroicon-o-information-circle')
                ->columnSpan(['default' => 3, 'xl' => 1])
                ->inlineLabel()
                ->schema([
                    TextEntry::make('reference'),
                    TextEntry::make('sponsorshipItem.external_name')->label('Item')->placeholder('—'),
                    TextEntry::make('quantity'),
                    TextEntry::make('amount')->money(fn (Donation $record): string => $record->currency ?: 'USD'),
                    IconEntry::make('is_recurring')->label('Recurring')->boolean()
                        ->falseIcon('heroicon-o-minus')->falseColor('gray'),
                    TextEntry::make('received_at')->label('Received At')->date('d M Y'),
                    TextEntry::make('preferredCountry.name')->label('Preferred Country')->placeholder('Not specified'),
                    TextEntry::make('dedication')->label('Notes')->placeholder('—'),
                ]),

            Section::make('Donor Information')
                ->icon('heroicon-o-user')
                ->columnSpan(['default' => 3, 'xl' => 1])
                ->inlineLabel()
                ->schema([
                    TextEntry::make('donor_name')->label('Donor Name')->placeholder('—'),
                    TextEntry::make('donor_type')
                        ->label('Donor Type')
                        ->badge()
                        ->color('info')
                        ->formatStateUsing(fn (?string $state): string => DonationForm::DONOR_TYPES[$state] ?? (string) $state)
                        ->placeholder('Not set'),
                    TextEntry::make('donor_email')->label('Contact Email')->icon('heroicon-o-envelope')->placeholder('—')->copyable(),
                    TextEntry::make('donor_phone')->label('Contact Phone')->icon('heroicon-o-phone')->placeholder('—'),
                    TextEntry::make('related_donations')
                        ->label('Related Donations')
                        ->state(fn (Donation $record): ?string => $record->relatedDonations()
                            ->map(fn (Donation $gift): string => $gift->reference.' ('.$gift->received_at?->format('d M Y').')')
                            ->implode(', ') ?: null)
                        ->placeholder('None on record'),
                ]),

            Section::make('Communication & Follow-Up')
                ->icon('heroicon-o-chat-bubble-left-right')
                ->columnSpan(['default' => 3, 'xl' => 1])
                ->afterHeader([
                    DonorEmail::noteAction('addCommunication', self::page(...), after: self::refreshPage(...))
                        ->label('Add Communication')
                        ->icon('heroicon-o-plus')
                        ->color('primary')
                        ->size('sm'),
                ])
                ->schema([
                    ViewEntry::make('timeline')
                        ->hiddenLabel()
                        ->view('filament.donations.communication-timeline'),

                    Section::make('Next Follow-Up')
                        ->icon('heroicon-o-calendar-days')
                        ->compact()
                        ->afterHeader([
                            DonorEmail::followUpAction('setFollowUp', self::page(...), after: self::refreshPage(...))->size('sm'),
                        ])
                        ->schema([
                            TextEntry::make('next_follow_up_on')
                                ->hiddenLabel()
                                ->date('d M Y')
                                ->weight(FontWeight::SemiBold)
                                ->color(fn (Donation $record): string => $record->next_follow_up_on?->isBefore(today()) ? 'danger' : 'gray')
                                ->placeholder('No upcoming follow-up'),
                            TextEntry::make('next_follow_up_note')->hiddenLabel()->visible(fn (Donation $record): bool => filled($record->next_follow_up_note)),
                        ]),
                ]),

            Section::make(fn (Donation $record): string => 'Linked Project ('.$record->projects->count().')')
                ->icon('heroicon-o-square-3-stack-3d')
                ->columnSpanFull()
                ->schema([
                    RepeatableEntry::make('projects')
                        ->hiddenLabel()
                        ->table([
                            TableColumn::make('Project Code'),
                            TableColumn::make('Type'),
                            TableColumn::make('Country'),
                            TableColumn::make('Stage'),
                            TableColumn::make('Status'),
                        ])
                        ->schema([
                            TextEntry::make('project_id')
                                ->color('primary')
                                ->weight(FontWeight::SemiBold)
                                ->url(fn (Project $record): string => ProjectResource::getUrl('view', ['record' => $record])),
                            TextEntry::make('wellType.name')->placeholder('—'),
                            TextEntry::make('country.name')->placeholder('Not set'),
                            TextEntry::make('status')
                                ->badge()
                                ->formatStateUsing(fn (?ProjectState $state): string => $state?->label() ?? '—')
                                ->color(fn (?ProjectState $state): string => $state?->color() ?? 'gray'),
                            TextEntry::make('work_status')
                                ->badge()
                                ->state(fn (Project $record): string => WorkStatus::of($record)->label())
                                ->color(fn (Project $record): string => WorkStatus::of($record)->color()),
                        ])
                        ->placeholder('No wells yet: the gift is not split into projects.'),
                ]),
        ]);
    }

    /** The donation open on the page, for the actions inside the panels. */
    private static function page(): Donation
    {
        /** @var ViewDonation $page */
        $page = Livewire::current();

        return $page->getRecord();
    }

    private static function refreshPage(): void
    {
        /** @var ViewDonation $page */
        $page = Livewire::current();
        $page->recorded();
    }

    /** The bar across the top: the gift, its money, and where things stand. */
    private static function summary(): Section
    {
        return Section::make()
            ->columnSpanFull()
            ->schema([
                Grid::make(['default' => 2, 'md' => 5])->schema([
                    TextEntry::make('reference')
                        ->hiddenLabel()
                        ->icon('heroicon-o-gift')
                        ->iconColor('primary')
                        ->size(TextSize::Large)
                        ->weight(FontWeight::Bold)
                        ->belowContent(fn (Donation $record): ?string => $record->sponsorshipItem?->external_name)
                        ->columnSpan(['default' => 2, 'md' => 1]),
                    TextEntry::make('amount')
                        ->money(fn (Donation $record): string => $record->currency ?: 'USD')
                        ->weight(FontWeight::Bold),
                    TextEntry::make('quantity')->weight(FontWeight::Bold),
                    TextEntry::make('project_status')
                        ->label('Project Status')
                        ->badge()
                        ->state(fn (Donation $record): array => array_map(fn (WorkStatus $s): string => $s->label(), self::projectStatuses($record)))
                        ->color(fn (string $state): string => collect(WorkStatus::cases())->first(fn (WorkStatus $s): bool => $s->label() === $state)?->color() ?? 'gray')
                        ->placeholder('No wells yet'),
                    TextEntry::make('communication_status')
                        ->label('Communication Status')
                        ->badge()
                        // Nothing recorded yet still shows, as "No Action".
                        ->state(fn (Donation $record): string => $record->communication_status?->value ?? 'none')
                        ->formatStateUsing(fn (string $state): string => CommunicationStatus::tryFrom($state)?->label() ?? 'No Action')
                        ->icon(fn (string $state): string => CommunicationStatus::tryFrom($state)?->icon() ?? 'heroicon-o-minus')
                        ->color(fn (string $state): string => CommunicationStatus::tryFrom($state)?->color() ?? 'gray'),
                ]),
            ]);
    }

    /**
     * Where the gift's wells stand, each status once (a gift for several
     * wells can have them at different points).
     *
     * @return list<WorkStatus>
     */
    public static function projectStatuses(Donation $donation): array
    {
        return $donation->projects
            ->map(fn (Project $project): WorkStatus => WorkStatus::of($project))
            ->unique(fn (WorkStatus $s): string => $s->value)
            ->values()
            ->all();
    }
}
