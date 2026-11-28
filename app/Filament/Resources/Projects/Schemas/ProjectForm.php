<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\Schemas;

use App\Crs\Models\Project as CrsProgramme;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\Region;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Donations\DonationResource;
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

    /**
     * One "Project Information" panel, open when the page opens and folded
     * away with its arrow, holding the sections two to a row (the client's
     * project page edits of 28 November 2026: shorter and more orderly,
     * every field and rule kept).
     */
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Project Information')
                ->icon('heroicon-o-square-3-stack-3d')
                ->columnSpanFull()
                ->collapsible()
                ->columns(['default' => 1, 'lg' => 2])
                ->schema(self::sections()),
        ]);
    }

    /** @return list<Section> */
    private static function sections(): array
    {
        return [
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

                    // The gift this well came from, beside the Project ID
                    // (client, 28 November 2026). Shown, never edited here.
                    TextEntry::make('donation.reference')
                        ->label('Donation ID')
                        ->placeholder('No donation: entered by hand')
                        ->url(fn (?Project $record): ?string => $record?->donation && DonationResource::canAccess()
                            ? DonationResource::getUrl('view', ['record' => $record->donation])
                            : null)
                        ->color(fn (?Project $record): ?string => $record?->donation && DonationResource::canAccess() ? 'primary' : null)
                        ->hidden(fn (string $operation): bool => $operation === 'create' || self::forPartner()),

                    // The CRS programme that paid for this well (merge day 4). Set
                    // here only: the CRS shows its wells read-only.
                    Select::make('crs_project_id')
                        ->label('CRS programme')
                        ->relationship('crsProgramme', 'project_code')
                        ->getOptionLabelFromRecordUsing(fn (CrsProgramme $programme): string => ($programme->project_code ?? '—').' · '.str($programme->title)->limit(60))
                        ->searchable(['project_code', 'title'])
                        ->helperText('Filled in for wells brought over from the CRS. Choose it for any other well.')
                        ->hidden(self::forPartner(...)),

                    Select::make('well_type_id')
                        ->label('Project type')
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
                        ->disabledOn('edit')
                        ->dehydrated(fn (string $operation): bool => $operation !== 'edit')
                        ->helperText(fn (string $operation): string => $operation === 'edit'
                            ? 'Changed with the stage actions, which check each move and record it.'
                            : 'Set here only because historical work arrives already finished.'),

                    Select::make('payment_status')
                        ->label('Funding')
                        ->options([
                            'not_funded' => 'Not funded',
                            'partially_funded' => 'Partially funded',
                            'ready_for_execution' => '70% funded',
                            'fully_funded' => 'Fully funded',
                        ])
                        ->default('not_funded')
                        ->disabledOn('edit')
                        ->dehydrated(fn (string $operation): bool => $operation !== 'edit')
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
                        ->live(),

                    Select::make('region_id')
                        ->label('Province / city')
                        ->options(fn (callable $get): array => $get('country_id')
                            ? Region::where('country_id', $get('country_id'))
                                ->orderBy('name')->pluck('name', 'id')->all()
                            : [])
                        ->disabled(fn (string $operation, ?Project $record): bool => self::lockedOnEdit($operation, $record))
                        ->placeholder('Whole country'),

                    TextInput::make('district')->label('District')->maxLength(255)
                        ->disabled(fn (string $operation, ?Project $record): bool => self::lockedOnEdit($operation, $record)),
                    TextInput::make('village')->label('Village / site')->maxLength(255)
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
                        ->dehydrated(fn (string $operation): bool => $operation !== 'edit'),

                    TextInput::make('latitude')->numeric(),
                    TextInput::make('longitude')->numeric(),
                ]),

            Section::make('Delivery')
                ->icon('heroicon-o-cube')
                ->compact()
                ->columns(2)
                ->schema([
                    TextInput::make('contracted_amount')->label('Cost')->numeric()->prefix('$')
                        ->disabledOn('edit')->dehydrated(fn (string $operation): bool => $operation !== 'edit'),
                    TextInput::make('amount_received')->label('Funds received')->numeric()->prefix('$')
                        ->hidden(self::forPartner(...))
                        ->disabledOn('edit')->dehydrated(fn (string $operation): bool => $operation !== 'edit'),
                    TextInput::make('actual_depth')->label('Actual depth (m)')->numeric(),
                    DatePicker::make('completed_at')->label('Completion date'),
                    DatePicker::make('closed_at')->label('Closed on'),
                ]),

            // The workbook's named Project Owner and next action owner, and its
            // master-record people fields. Internal to the charity.
            Section::make('Ownership & Next Action')
                ->icon('heroicon-o-user-group')
                ->compact()
                ->hidden(self::forPartner(...))
                ->columns(3)
                ->schema([
                    Select::make('project_owner_id')->label('Project owner')->options(fn (): array => self::staff())->searchable(),
                    Select::make('engineer_id')->label('Engineer')->options(fn (): array => self::staff())->searchable(),
                    TextInput::make('contractor_name')->label('Contractor')->maxLength(255),

                    TextInput::make('next_action')->label('Next action')->maxLength(255)->columnSpan(1),
                    Select::make('next_action_owner_id')->label('Next action owner')->options(fn (): array => self::staff())->searchable()
                        ->requiredWith('next_action'),
                    // The workbook: "due date required for next action".
                    DatePicker::make('next_action_due')->label('Next action due')->requiredWith('next_action'),

                    DatePicker::make('stage_target_date')
                        ->label('Target date for the current stage')
                        ->helperText('Leave empty to use the stage durations.'),
                ]),

            // The well's money as Finance set it (Finance workflow, 28 November
            // 2026). Shown here and changed only with Budget on the Payments
            // tab, which records who approved it and when.
            Section::make('Finance')
                ->icon('heroicon-o-banknotes')
                ->compact()
                ->columnSpanFull()
                ->columns(4)
                ->hidden(fn (string $operation): bool => $operation === 'create' || self::forPartner())
                ->description('Set by Finance with Financial details.')
                ->schema([
                    TextEntry::make('approved_budget')->label('Approved budget')->money('USD')->placeholder('Not approved yet'),
                    TextEntry::make('admin_fee')->label('Admin fee')->money('USD')->placeholder('—'),
                    TextEntry::make('budgetApprovedBy.name')->label('Approved by')
                        ->state(fn (?Project $record): ?string => $record?->budgetApprovedBy
                            ? $record->budgetApprovedBy->name.($record->budget_approved_at ? ', '.$record->budget_approved_at->format('d M Y') : '')
                            : null)
                        ->placeholder('—'),
                    TextEntry::make('donor_restriction')->label('Donor restriction')->placeholder('None'),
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
                        ->label('Donor name')
                        ->maxLength(255)
                        ->helperText('For work entered by hand, where the gift was never in this system.'),

                    Textarea::make('dedication')
                        ->rows(2)
                        ->helperText('Appears on the well.'),

                    Textarea::make('entry_note')
                        ->label('Entry note')
                        ->rows(2)
                        ->columnSpanFull()
                        ->helperText('Where this record came from, if it is worth saying.'),
                ]),
        ];
    }
}
