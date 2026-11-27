<?php

namespace App\Crs\Filament\Resources\ProjectResource\Infolists;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Helpers\CountryHelper;
use App\Crs\Support\ProgramImpactSectors;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;

class ProjectInfolist
{
    // Helper method for form-field container styling
    private static function formFieldClass(): array
    {
        return [
            'class' => 'bg-gray-50/70 dark:bg-white/[0.03] px-4 py-2.5 rounded-xl border border-gray-200/80 dark:border-white/10 shadow-2xs'
        ];
    }

    /** @param array<string, string> $fields */
    private static function impactMetrics(string $heading, array $fields, array $visibility = []): Fieldset
    {
        $entries = [];

        foreach ($fields as $field => $label) {
            $entries[] = TextEntry::make($field)
                ->label($label)
                ->numeric()
                ->visible($visibility[$field] ?? true)
                ->placeholder('—')
                ->extraAttributes(self::formFieldClass());
        }

        return Fieldset::make($heading)->schema($entries)->columns(3)->columnSpanFull();
    }

    public static function configure(Schema $schema): Schema
    {
        $matchesSector = fn (string|array $keywords): bool => ProgramImpactSectors::matches($schema->getRecord()?->category?->name, $keywords);

        return $schema
            ->components([
                // ==========================================
                // 1. PROGRAMS BASIC INFO
                // ==========================================
                Section::make('Programs Basic Info')
                    ->icon('heroicon-o-information-circle')
                    ->collapsible()
                    ->schema([
                        TextEntry::make('project_code')
                            ->label('Program Code')
                            ->placeholder('—')
                            ->fontFamily('mono')
                            ->weight('bold')
                            ->copyable()
                            ->badge()
                            ->color('gray')
                            ->extraAttributes(self::formFieldClass())
                            ->columnSpanFull(),

                        Grid::make(3)->schema([
                            TextEntry::make('sub_code')
                                ->label('Submittable Code')
                                ->weight('medium')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('title')
                                ->label('Program Name')
                                ->weight('semibold')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('start_date')
                                ->label('Start Date')
                                ->weight('medium')
                                ->date('d/m/Y')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),
                        ]),

                        Grid::make(3)->schema([
                            TextEntry::make('country')
                                ->label('Country')
                                ->weight('medium')
                                ->formatStateUsing(fn($state) => $state ? CountryHelper::counterName($state) : null)
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('donate_type')
                                ->label('Program Type')
                                ->badge()
                                ->color(fn(string $state): string => match ($state) {
                                    'Cash' => 'success',
                                    'In_kind' => 'info',
                                    default => 'gray',
                                })
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('end_date')
                                ->label('End Date')
                                ->weight('medium')
                                ->date('d/m/Y')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),
                        ]),

                        Grid::make(5)->schema([
                            TextEntry::make('office')
                                ->label('Office')
                                ->weight('medium')
                                ->formatStateUsing(fn($state) => $state ? str($state)->headline() : null)
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('region')
                                ->label('Region')
                                ->weight('medium')
                                ->formatStateUsing(fn($state) => $state ? str($state)->headline() : null)
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('state')
                                ->label('State')
                                ->weight('medium')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('city_new')
                                ->label('Cities')
                                ->weight('medium')
                                ->formatStateUsing(fn($state) => !empty($state) ? (is_array($state) ? implode(', ', $state) : (string) $state) : null)
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('partner.name')
                                ->label('Partner')
                                ->weight('semibold')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),
                        ]),

                        TextEntry::make('description')
                            ->label('Description')
                            ->weight('normal')
                            ->placeholder('—')
                            ->extraAttributes(self::formFieldClass())
                            ->columnSpanFull(),

                        Fieldset::make('Expected Impact')
                            ->schema([
                                TextEntry::make('expected_households')
                                    ->label('Households')
                                    ->weight('semibold')
                                    ->numeric()
                                    ->placeholder('—')
                                    ->extraAttributes(self::formFieldClass()),

                                TextEntry::make('expected_individuals')
                                    ->label('Individuals')
                                    ->weight('semibold')
                                    ->numeric()
                                    ->placeholder('—')
                                    ->extraAttributes(self::formFieldClass()),
                            ])
                            ->columns(2),
                    ]),

                // ==========================================
                // 2. PROGRAM OPERATION COMPLIANCE
                // ==========================================
                Section::make('Program Operation Compliance')
                    ->icon('heroicon-o-check-badge')
                    ->collapsible()
                    ->schema([
                        Grid::make(4)->schema([
                            IconEntry::make('proposal')
                                ->label('Proposal')
                                ->boolean()
                                ->extraAttributes(self::formFieldClass()),

                            IconEntry::make('mou_fa')
                                ->label('Signed MOU or FA')
                                ->boolean()
                                ->extraAttributes(self::formFieldClass()),

                            IconEntry::make('report')
                                ->label('Completion Report')
                                ->boolean()
                                ->extraAttributes(self::formFieldClass()),

                            IconEntry::make('interim_report')
                                ->label('Interim Report')
                                ->boolean()
                                ->extraAttributes(self::formFieldClass()),
                        ]),

                        Fieldset::make('Compliance Objection')
                            ->schema([
                                TextEntry::make('objection_status')
                                    ->label('Status')
                                    ->state(fn ($record): string => $record?->objection ? 'Objection raised' : 'No objection recorded')
                                    ->badge()
                                    ->color(fn ($record): string => $record?->objection ? 'danger' : 'gray')
                                    ->icon(fn ($record): string => $record?->objection
                                        ? 'heroicon-o-exclamation-triangle'
                                        : 'heroicon-o-check-circle')
                                    ->extraAttributes(self::formFieldClass()),
                                TextEntry::make('objection_reason')
                                    ->label('Reason for objection')
                                    ->placeholder('No reason was recorded for this objection.')
                                    ->visible(fn($record): bool => (bool) $record?->objection)
                                    ->prose()
                                    ->extraAttributes(self::formFieldClass()),
                            ])
                            ->columns(1)
                            ->columnSpanFull(),
                        Grid::make(2)->schema([
                            TextEntry::make('interim_report_due_date')
                                ->label('Interim Report Due Date')
                                ->weight('medium')
                                ->date('d/m/Y')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('completion_report_due_date')
                                ->label('Completion Report Due Date')
                                ->weight('medium')
                                ->date('d/m/Y')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),
                        ]),

                    ]),

                // ==========================================
                // 3. PROGRAMS PROGRESS TRACKING
                // ==========================================
                Section::make('Programs Progress Tracking')
                    ->icon('heroicon-o-arrow-path')
                    ->collapsible()
                    ->schema([
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn($state) => $state instanceof ProjectStatus ? $state->getLabel() : $state)
                            ->color(fn($state): string => match ($state instanceof ProjectStatus ? $state->value : (string) $state) {
                                'completed', 'active' => 'success',
                                'pending', 'on_hold' => 'warning',
                                'cancelled' => 'danger',
                                default => 'primary',
                            })
                            ->placeholder('—')
                            ->extraAttributes(self::formFieldClass())
                            ->columnSpanFull(),

                        TextEntry::make('why_pendding')
                            ->label('Reason')
                            ->weight('medium')
                            ->placeholder('—')
                            ->extraAttributes(self::formFieldClass())
                            ->columnSpanFull(),
                    ]),

                // ==========================================
                // 4. IN-KIND
                // ==========================================
                Section::make('In-Kind')
                    ->icon('heroicon-o-gift')
                    ->collapsible()
                    ->visible(fn($record) => $record?->donate_type === 'In_kind')
                    ->schema([
                        Grid::make(3)->schema([
                            TextEntry::make('donner_name')
                                ->label('Donor Name')
                                ->weight('semibold')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('destination')
                                ->label('Destination')
                                ->weight('medium')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('container_order_num')
                                ->label('Container Order No.')
                                ->fontFamily('mono')
                                ->weight('medium')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),
                        ]),

                        TextEntry::make('donation_description')
                            ->label('Program Description')
                            ->weight('normal')
                            ->placeholder('—')
                            ->extraAttributes(self::formFieldClass())
                            ->columnSpanFull(),

                        Grid::make(5)->schema([
                            TextEntry::make('shipping')
                                ->label('Shipping')
                                ->weight('medium')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('handling')
                                ->label('Handling')
                                ->weight('medium')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('tracking_number')
                                ->label('Tracking Number')
                                ->fontFamily('mono')
                                ->weight('medium')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('valuation')
                                ->label('Valuation')
                                ->weight('semibold')
                                ->money('USD')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('distribution_cost')
                                ->label('Distribution Cost')
                                ->weight('semibold')
                                ->money('USD')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),
                        ]),

                        Grid::make(4)->schema([
                            TextEntry::make('bill_of_lading')
                                ->label('Bill of Lading')
                                ->icon('heroicon-m-arrow-top-right-on-square')
                                ->iconPosition('after')
                                ->color('primary')
                                ->url(fn($state) => $state)
                                ->openUrlInNewTab()
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('tracking_link')
                                ->label('Tracking Link')
                                ->icon('heroicon-m-arrow-top-right-on-square')
                                ->iconPosition('after')
                                ->color('primary')
                                ->url(fn($state) => $state)
                                ->openUrlInNewTab()
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('valuation_link')
                                ->label('Valuation URL')
                                ->icon('heroicon-m-arrow-top-right-on-square')
                                ->iconPosition('after')
                                ->color('primary')
                                ->url(fn($state) => $state)
                                ->openUrlInNewTab()
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('delivery_confirmation')
                                ->label('Delivery Confirmation')
                                ->icon('heroicon-m-arrow-top-right-on-square')
                                ->iconPosition('after')
                                ->color('primary')
                                ->url(fn($state) => $state)
                                ->openUrlInNewTab()
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),
                        ])->columnSpanFull(),
                    ]),

                // ==========================================
                // 5. FINANCIAL
                // ==========================================
                Section::make('Financial')
                    ->icon('heroicon-o-banknotes')
                    ->collapsible()
                    ->schema([
                        Grid::make(3)->schema([
                            TextEntry::make('donor_cost')
                                ->label('Donor Cost')
                                ->money('USD')
                                ->weight('semibold')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('award_amount')
                                ->label('Award Amount')
                                ->money('USD')
                                ->weight('semibold')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('cost_per_unit')
                                ->label('Cost Per Unit')
                                ->money('USD')
                                ->weight('semibold')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),
                        ]),
                    ]),

                // ==========================================
                // 6. CLASSIFICATION
                // ==========================================
                Section::make('Classification')
                    ->icon('heroicon-o-tag')
                    ->collapsible()
                    ->schema([
                        Grid::make(3)->schema([
                            TextEntry::make('category.name')
                                ->label('Main Category')
                                ->weight('medium')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('subCategory.name')
                                ->label('Sub Category')
                                ->weight('medium')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('childCategory.name')
                                ->label('Child Category')
                                ->weight('medium')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),
                        ]),

                        Grid::make(3)->schema([
                            TextEntry::make('project_type')
                                ->label('Program Type')
                                ->weight('medium')
                                ->formatStateUsing(fn($state) => $state ? str($state)->headline() : null)
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('program_duration')
                                ->label('Program Duration')
                                ->weight('medium')
                                ->formatStateUsing(fn($state) => $state ? str($state)->headline() : null)
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('program_for')
                                ->label('Program For')
                                ->weight('medium')
                                ->formatStateUsing(fn($state) => $state ? str($state)->headline() : null)
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),
                        ]),

                        Grid::make(3)->schema([
                            TextEntry::make('donationCategory.name')
                                ->label('Program Classification')
                                ->weight('medium')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('donationSubCategory.name')
                                ->label('Program Sub Sector')
                                ->weight('medium')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('donationChildCategory.name')
                                ->label('Program Child Sector')
                                ->weight('medium')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),
                        ]),

                        Grid::make(2)->schema([
                            TextEntry::make('goals.name')
                                ->label('SDG Goals')
                                ->badge()
                                ->color('primary')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('beneficiaryTypes.name')
                                ->label('Beneficiary Types')
                                ->badge()
                                ->color('info')
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),
                        ]),

                        TextEntry::make('sustainability')
                            ->label('Sustainability')
                            ->weight('medium')
                            ->formatStateUsing(fn($state) => $state ? str($state)->headline() : null)
                            ->placeholder('—')
                            ->extraAttributes(self::formFieldClass()),
                    ]),

                // ==========================================
                // 7. IMPACT
                // ==========================================
                Section::make('Impact')
                    ->icon('heroicon-o-chart-bar')
                    ->collapsible()
                    ->schema([
                        RepeatableEntry::make('projectNationalities')
                            ->hiddenLabel()
                            ->state(fn($record) => DB::table('nationality_project')
                                ->where('project_id', $record?->id)
                                ->get()
                                ->toArray())
                            ->schema([
                                TextEntry::make('nationality_code')
                                    ->label('Nationality')
                                    ->weight('bold')
                                    ->formatStateUsing(fn($state) => CountryHelper::nationalities()[$state] ?? $state)
                                    ->placeholder('—')
                                    ->extraAttributes(self::formFieldClass()),

                                Grid::make(2)->schema([
                                    TextEntry::make('families_households')
                                        ->label('Families / Households')
                                        ->weight('semibold')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),

                                    TextEntry::make('individuals')
                                        ->label('Individuals')
                                        ->weight('semibold')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),
                                ]),

                                Grid::make(3)->schema([
                                    TextEntry::make('boys')
                                        ->label('Boys')
                                        ->weight('medium')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),

                                    TextEntry::make('girls')
                                        ->label('Girls')
                                        ->weight('medium')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),

                                    TextEntry::make('total_children')
                                        ->label('Total Children')
                                        ->weight('semibold')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),

                                    TextEntry::make('adult_male')
                                        ->label('Adult Male')
                                        ->weight('medium')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),

                                    TextEntry::make('adult_female')
                                        ->label('Adult Female')
                                        ->weight('medium')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),

                                    TextEntry::make('total_adults')
                                        ->label('Total Adults')
                                        ->weight('semibold')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),

                                    TextEntry::make('elderly_male')
                                        ->label('Elderly Male')
                                        ->weight('medium')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),

                                    TextEntry::make('elderly_female')
                                        ->label('Elderly Female')
                                        ->weight('medium')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),

                                    TextEntry::make('total_elderly')
                                        ->label('Total Elderly')
                                        ->weight('semibold')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),

                                    TextEntry::make('disabled_male')
                                        ->label('PWSN Male')
                                        ->weight('medium')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),

                                    TextEntry::make('disabled_female')
                                        ->label('PWSN Female')
                                        ->weight('medium')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),

                                    TextEntry::make('total_disabled')
                                        ->label('Total PWSN')
                                        ->weight('semibold')
                                        ->numeric()
                                        ->placeholder('—')
                                        ->extraAttributes(self::formFieldClass()),
                                ]),

                                self::impactMetrics('Food Security', [
                                    'meat_protein' => 'Meat Protein',
                                    'food_parcel' => 'Food Parcel',
                                    'calories' => 'Calories',
                                    'meals' => 'Meals',
                                ])->visible(fn (): bool => $matchesSector(ProgramImpactSectors::FOOD)),
                                self::impactMetrics('Water Access', [
                                    'wells' => 'Wells',
                                    'water_truck' => 'Water Trucks',
                                    'water_bottles' => 'Water Bottles',
                                    'liters' => 'Liters',
                                ])->visible(fn (): bool => $matchesSector(ProgramImpactSectors::WATER)),
                                self::impactMetrics('Medical Mission', [
                                    'consultations' => 'Consultations',
                                    'surgeries' => 'Surgeries',
                                    'trainees' => 'Trainees',
                                ])->visible(fn (): bool => $matchesSector(ProgramImpactSectors::MEDICAL)),
                                self::impactMetrics('Other Beneficiaries', [
                                    'shelter' => 'Shelter',
                                    'mothers_and_newborns' => 'Mothers and Newborns',
                                    'shelter_displaced' => 'IDPs & Refugees',
                                    'orphans' => 'Orphans',
                                    'animals' => 'Livestock',
                                    'masjid' => 'Mosque',
                                ], [
                                    'shelter' => fn (): bool => $matchesSector(ProgramImpactSectors::SHELTER),
                                    'masjid' => fn (): bool => $matchesSector(ProgramImpactSectors::MOSQUE),
                                ]),
                            ])
                            ->columnSpanFull(),
                    ]),

                // ==========================================
                // 8. DOCUMENTATION
                // ==========================================
                Section::make('Documentation')
                    ->icon('heroicon-o-link')
                    ->collapsible()
                    ->schema([
                        Grid::make(2)->schema([
                            TextEntry::make('documents_link')
                                ->label('Documents Link')
                                ->icon('heroicon-m-arrow-top-right-on-square')
                                ->iconPosition('after')
                                ->color('primary')
                                ->url(fn($state) => $state)
                                ->openUrlInNewTab()
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('media_link')
                                ->label('Media Link')
                                ->icon('heroicon-m-arrow-top-right-on-square')
                                ->iconPosition('after')
                                ->color('primary')
                                ->url(fn($state) => $state)
                                ->openUrlInNewTab()
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('air_link')
                                ->label('Media Air Link')
                                ->icon('heroicon-m-arrow-top-right-on-square')
                                ->iconPosition('after')
                                ->color('primary')
                                ->url(fn($state) => $state)
                                ->openUrlInNewTab()
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),

                            TextEntry::make('program_report_link')
                                ->label('Project Impact Link')
                                ->icon('heroicon-m-arrow-top-right-on-square')
                                ->iconPosition('after')
                                ->color('primary')
                                ->url(fn($state) => $state)
                                ->openUrlInNewTab()
                                ->placeholder('—')
                                ->extraAttributes(self::formFieldClass()),
                        ]),
                    ]),

                // ==========================================
                // 9. GENERAL NOTES
                // ==========================================
                \App\Platform\Wells\CrsProgrammeWells::section(),

                Section::make('General Notes')
                    ->icon('heroicon-o-document-text')
                    ->collapsible()
                    ->schema([
                        TextEntry::make('notes')
                            ->label('Notes')
                            ->weight('medium')
                            ->placeholder('—')
                            ->extraAttributes(self::formFieldClass())
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
