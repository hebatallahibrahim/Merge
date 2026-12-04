<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\Schemas;

use App\Crs\Models\Project as CrsProgramme;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Used both for editing and for entering work that predates the system.
 *
 * A gift-driven project fills most of this in as it progresses. A
 * historical one is typed in, so the fields a gift would have supplied —
 * the donor, the stage, the completion date — are all editable here.
 *
 * Stage, funding, money and partner are only settable on create. On a
 * live project they move through the stage and funding actions, which
 * check each step and write the history; editing them here bypassed
 * both. Disabled fields are not dehydrated, so saving leaves them as
 * they are rather than blanking them.
 */
class ProjectForm
{
    private static function forPartner(): bool
    {
        return auth()->user()?->isPartner() ?? false;
    }

    private static function isAdministrator(): bool
    {
        return auth()->user()?->role === UserRole::Administrator;
    }

    /**
     * The well's identity and place are fixed once it is contracted: a
     * change then goes through a change request, and an Administrator
     * applies the approved one here (every such edit is logged in
     * project_field_changes). Before that, the team is still deciding them.
     */
    private static function lockedOnEdit(string $operation, ?Project $record): bool
    {
        if ($operation !== 'edit' || auth()->user()?->role === UserRole::Administrator) {
            return false;
        }

        return $record !== null && ! in_array($record->status::getMorphClass(), ['donation_received', 'country_assigned', 'implementer_assigned'], true);
    }

    /** @return array<int, string> the charity's working staff */
    private static function staff(): array
    {
        return User::query()->orderBy('name')->get()
            ->filter(fn (User $u): bool => $u->role !== null && ! $u->role->isReadOnly())
            ->mapWithKeys(fn (User $u): array => [$u->getKey() => $u->name])
            ->all();
    }

    public static function configure(Schema $schema): Schema
    {
        // Two sections side by side rather than one long column, so the
        // project page is shorter (client, "WMS UI edits", 28 November 2026).
        return $schema->columns(2)->components([
            Section::make('Identity')
                ->icon('heroicon-o-identification')
                ->compact()
                ->columns(2)
                ->schema([
                    TextInput::make('project_id')
                        ->label('Project ID')
                        ->maxLength(255)
                        ->helperText('CRS format, e.g. P-IH-WSH-2026-00437. Leave empty and the next one is issued. Once saved, only an Administrator can change it.')
                        // A clash used to reach the database and end in an error page.
                        ->unique(table: Project::class, column: 'project_id', ignoreRecord: true)
                        // The permanent Project ID: set once, changed only by an Administrator.
                        ->disabled(fn (string $operation): bool => $operation === 'edit' && auth()->user()?->role !== UserRole::Administrator),

                    // The gift the well came from, beside its Project ID.
                    TextEntry::make('donation.reference')
                        ->label('Donation ID')
                        ->placeholder('No gift: entered by hand')
                        ->hiddenOn('create')
                        ->hidden(self::forPartner(...)),

                    // The CRS programme that paid for this well (merge day 4). Set
                    // here only: the CRS shows its wells read-only.
                    Select::make('crs_project_id')
                        ->label('CRS Programme')
                        ->relationship('crsProgramme', 'project_code')
                        ->getOptionLabelFromRecordUsing(fn (CrsProgramme $programme): string => ($programme->project_code ?? '—').' · '.str($programme->title)->limit(60))
                        ->searchable(['project_code', 'title'])
                        ->helperText('Filled in for wells brought over from the CRS. Choose it for any other well.')
                        ->hidden(self::forPartner(...)),

                    Select::make('well_type_id')
                        ->label('Project Type')
                        ->options(fn (): array => WellType::where('is_active', true)
                            ->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->disabled(fn (string $operation, ?Project $record): bool => self::lockedOnEdit($operation, $record))
                        ->required(),

                    Select::make('status')
                        ->label('Stage')
                        ->options([
                            'donation_received' => 'Donation Received',
                            'country_assigned' => 'Location Assigned',
                            'implementer_assigned' => 'Partner Assigned',
                            'contracted' => 'Contracted',
                            'drilling' => 'Drilling',
                            'construction' => 'Construction',
                            'inauguration' => 'Inauguration',
                            'closed' => 'Closed',
                            'cancelled' => 'Cancelled',
                        ])
                        ->default('donation_received')
                        ->required()
                        ->live()
                        // Only an Administrator enters a well past its first
                        // stage (historical work); for anyone else a new well
                        // starts at Donation Received (audit R-06).
                        ->disabled(fn (string $operation): bool => $operation === 'edit' || ! self::isAdministrator())
                        ->dehydrated(fn (string $operation): bool => $operation !== 'edit' && self::isAdministrator())
                        ->helperText(fn (string $operation): string => match (true) {
                            $operation === 'edit' => 'Changed with the stage actions, which check each move and record it.',
                            self::isAdministrator() => 'Set here only because historical work arrives already finished.',
                            default => 'A new well starts at Donation Received and moves on with the stage actions.',
                        }),

                    Select::make('payment_status')
                        ->label('Funding Status')
                        ->options(collect(PaymentStatus::cases())->mapWithKeys(fn (PaymentStatus $s): array => [$s->value => $s->label()])->all())
                        ->default('not_funded')
                        // Funding is recorded by Finance as money arrives, and
                        // the status follows on its own: Fully Funded once the
                        // funds received reach the contract price.
                        ->helperText(fn (string $operation): ?string => $operation === 'edit'
                            ? 'Set automatically from the funds received against the contract price.' : null)
                        ->disabled(fn (string $operation): bool => $operation === 'edit' || ! self::isAdministrator())
                        ->dehydrated(fn (string $operation): bool => $operation !== 'edit' && self::isAdministrator())
                        ->hidden(self::forPartner(...))
                        ->required(),
                ]),

            Section::make('Location & Partner')
                ->icon('heroicon-o-map-pin')
                ->compact()
                ->columns(2)
                ->schema([
                    Select::make('country_id')
                        ->label('Country')
                        ->options(fn (): array => Country::where('is_active', true)
                            ->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->disabled(fn (string $operation, ?Project $record): bool => self::lockedOnEdit($operation, $record))
                        // A well past its first stage has a place.
                        ->required(fn (string $operation, callable $get): bool => $operation === 'create' && self::isAdministrator()
                            && ! in_array($get('status'), [null, 'donation_received', 'cancelled'], true))
                        ->live(),

                    Select::make('region_id')
                        ->label('Province / City')
                        ->options(fn (callable $get): array => $get('country_id')
                            ? Region::where('country_id', $get('country_id'))
                                ->orderBy('name')->pluck('name', 'id')->all()
                            : [])
                        ->disabled(fn (string $operation, ?Project $record): bool => self::lockedOnEdit($operation, $record))
                        ->placeholder('Whole country'),

                    TextInput::make('district')->label('District')->maxLength(255)
                        ->disabled(fn (string $operation, ?Project $record): bool => self::lockedOnEdit($operation, $record)),
                    TextInput::make('village')->label('Village / Site')->maxLength(255)
                        ->disabled(fn (string $operation, ?Project $record): bool => self::lockedOnEdit($operation, $record))
                        ->helperText(fn (string $operation, ?Project $record): ?string => self::lockedOnEdit($operation, $record)
                            ? 'Fixed once contracted: request a change on the Change requests tab.' : null),

                    Select::make('implementer_id')
                        ->label('Partner')
                        ->options(fn (callable $get): array => $get('country_id')
                            ? Implementer::whereHas('countries', fn ($q) => $q->whereKey($get('country_id')))
                                ->orderBy('name')->pluck('name', 'implementers.id')->all()
                            : Implementer::orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        // On a live project the partner comes from the signed
                        // contract; changing it here would leave the contract
                        // naming someone else.
                        ->disabledOn('edit')
                        ->dehydrated(fn (string $operation): bool => $operation !== 'edit')
                        // A well entered at Partner Assigned or later has its partner.
                        ->required(fn (string $operation, callable $get): bool => $operation === 'create' && self::isAdministrator()
                            && ! in_array($get('status'), [null, 'donation_received', 'country_assigned', 'cancelled'], true)),

                    TextInput::make('latitude')->numeric(),
                    TextInput::make('longitude')->numeric(),
                ]),

            // The money, apart from the well's delivery: Actual Depth sat among
            // the funding fields and read as one of them (client, 4 December 2026).
            Section::make('Funding')
                ->icon('heroicon-o-banknotes')
                ->compact()
                ->columns(2)
                ->schema([
                    TextInput::make('contracted_amount')->label('Committed Amount (Contract Price)')->numeric()->prefix('$')
                        ->disabledOn('edit')->dehydrated(fn (string $operation): bool => $operation !== 'edit'),
                    TextInput::make('amount_received')->label('Funds Received')->numeric()->prefix('$')
                        ->hidden(self::forPartner(...))
                        ->disabled(fn (string $operation): bool => $operation === 'edit' || ! self::isAdministrator())
                        ->dehydrated(fn (string $operation): bool => $operation !== 'edit' && self::isAdministrator()),

                    // Set by Finance with "Approved Budget", shown here so the
                    // record reads whole. Not part of this form's save.
                    TextEntry::make('admin_fee')->label('Administrative Fee')->money('USD')->placeholder('—')
                        ->helperText(fn (?Project $record): ?string => $record?->admin_fee_rate !== null ? (float) $record->admin_fee_rate.'% of the donation' : null)
                        ->hiddenOn('create')->hidden(self::forPartner(...)),
                    TextEntry::make('net_donation')->label('Net Donation (After Administrative Fee)')
                        ->state(fn (?Project $record): ?string => ($gift = $record?->donation?->amountPerProject()) !== null
                            ? '$'.number_format($gift - (float) ($record->admin_fee ?? 0), 2) : null)
                        ->placeholder('No donation linked')
                        ->hiddenOn('create')->hidden(self::forPartner(...)),
                    TextEntry::make('approved_budget')->label('Approved Budget')->money('USD')->placeholder('Not approved yet')
                        ->hiddenOn('create')->hidden(self::forPartner(...)),
                    TextEntry::make('budget_approved')->label('Budget Approved By')
                        ->state(fn (?Project $record): ?string => $record?->budget_approved_at !== null
                            ? ($record->budgetApprovedBy?->name ?? 'unknown').', '.$record->budget_approved_at->format('d M Y') : null)
                        ->placeholder('—')
                        ->hiddenOn('create')->hidden(self::forPartner(...)),
                    TextEntry::make('donor_restriction')->label('Donor Restriction')->placeholder('None')
                        ->columnSpanFull()
                        ->hiddenOn('create')->hidden(self::forPartner(...)),
                ]),

            Section::make('Delivery')
                ->icon('heroicon-o-cube')
                ->compact()
                ->columns(2)
                ->schema([
                    // The depth drilled, entered once the well is finished. It
                    // goes on the final and donor reports and to the CRM.
                    TextInput::make('actual_depth')->label('Actual Depth (m)')->numeric()
                        ->helperText('The depth drilled, once the well is finished.'),
                    DatePicker::make('completed_at')->label('Completion Date'),
                    DatePicker::make('closed_at')->label('Closed On')
                        ->required(fn (string $operation, callable $get): bool => $operation === 'create' && self::isAdministrator() && $get('status') === 'closed'),
                ]),

            // The workbook's named Project Owner and next action owner, and its
            // master-record people fields. Internal to the charity.
            Section::make('Ownership & Next Action')
                ->icon('heroicon-o-user-group')
                ->compact()
                ->hidden(self::forPartner(...))
                ->columns(3)
                ->schema([
                    Select::make('project_owner_id')->label('Project Owner')->options(fn (): array => self::staff())->searchable(),
                    Select::make('engineer_id')->label('Engineer')->options(fn (): array => self::staff())->searchable(),
                    TextInput::make('contractor_name')->label('Contractor')->maxLength(255),

                    TextInput::make('next_action')->label('Next Action')->maxLength(255)->columnSpan(1),
                    Select::make('next_action_owner_id')->label('Next Action Owner')->options(fn (): array => self::staff())->searchable()
                        ->requiredWith('next_action'),
                    // The workbook: "due date required for next action".
                    DatePicker::make('next_action_due')->label('Next Action Due')->requiredWith('next_action'),

                    DatePicker::make('stage_target_date')
                        ->label('Target Date for the Current Stage')
                        ->helperText('Leave empty to use the stage durations.'),
                ]),

            Section::make('Donor')
                ->icon('heroicon-o-heart')
                ->compact()
                ->columnSpanFull()
                // The donor and the gift are the charity's business, not the
                // partner's (6 November 2026). It sees the price it is paid.
                ->hidden(self::forPartner(...))
                ->columns(2)
                ->schema([
                    TextInput::make('historical_donor_name')
                        ->label('Donor Name')
                        ->maxLength(255)
                        ->helperText('For work entered by hand, where the gift was never in this system.'),

                    Textarea::make('dedication')
                        ->rows(2)
                        ->helperText('Appears on the well.'),

                    Textarea::make('entry_note')
                        ->label('Entry Note')
                        ->rows(2)
                        ->columnSpanFull()
                        ->helperText('Where this record came from, if it is worth saying.'),
                ]),
        ]);
    }
}
