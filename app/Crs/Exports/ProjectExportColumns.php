<?php

namespace App\Crs\Exports;

use App\Crs\Helpers\CountryHelper;
use App\Crs\Models\DonationCategory;
use pxlrbt\FilamentExcel\Columns\Column;

class ProjectExportColumns
{
    /**
     * Map of all key identifiers to Filament Excel Column definitions (86 unique fields).
     * Ordered exactly as defined in ProjectForm.php.
     */
    public static function all(): array
    {
        return [
            // --- Programs Basic Info (14) ---
            'project_code' => Column::make('project_code')->heading('Program Code'),
            'sub_code' => Column::make('sub_code')->heading('Submittable Code'),
            'title' => Column::make('title')->heading('Program Name'),

            'start_date' => Column::make('start_date')
                ->heading('Start Date')
                ->getStateUsing(fn($record) => $record->start_date ? \Carbon\Carbon::parse($record->start_date)->format('d/m/Y') : '-'),
            'end_date' => Column::make('end_date')
                ->heading('End Date')
                ->getStateUsing(fn($record) => $record->end_date ? \Carbon\Carbon::parse($record->end_date)->format('d/m/Y') : '-'),

            'country' => Column::make('country')
                ->heading('Country')
                ->getStateUsing(fn($record) => $record->country ? CountryHelper::counterName($record->country) : '-'),
            'donate_type' => Column::make('donate_type')
                ->heading('Program Type')
                ->getStateUsing(fn($record) => static::formatValue($record->donate_type)),
            'office' => Column::make('office')
                ->heading('Office')
                ->getStateUsing(fn($record) => static::formatValue($record->office)),
            'region' => Column::make('region')
                ->heading('Region')
                ->getStateUsing(fn($record) => static::formatValue($record->region)),
            'state' => Column::make('state')->heading('State'),
            'city_new' => Column::make('city_new')
                ->heading('Cities')
                ->getStateUsing(fn($record) => !empty($record->city_new)
                    ? (is_array($record->city_new) ? implode(', ', $record->city_new) : (string) $record->city_new)
                    : '-'),
            'partner' => Column::make('partner.name')->heading('Partner'),
            'description' => Column::make('description')->heading('Description'),
            'expected_households' => Column::make('expected_households')->heading('Expected Households'),
            'expected_individuals' => Column::make('expected_individuals')->heading('Expected Individuals'),

            // --- Program Operation Compliance (6) ---
            'proposal' => Column::make('proposal')
                ->heading('Proposal')
                ->getStateUsing(fn($record) => $record->proposal ? 'Yes' : 'No'),
            'mou_fa' => Column::make('mou_fa')
                ->heading('Signed MOU or FA')
                ->getStateUsing(fn($record) => $record->mou_fa ? 'Yes' : 'No'),
            'report' => Column::make('report')
                ->heading('Completion Report')
                ->getStateUsing(fn($record) => $record->report ? 'Yes' : 'No'),
            'interim_report' => Column::make('interim_report')
                ->heading('Interim Report')
                ->getStateUsing(fn($record) => $record->interim_report ? 'Yes' : 'No'),
            'objection' => Column::make('objection')
                ->heading('Objection')
                ->getStateUsing(fn($record) => $record->objection ? 'Objection' : 'No Objections'),
            'objection_reason' => Column::make('objection_reason')
                ->heading('Objection Reason')
                ->getStateUsing(fn($record) => $record->objection ? ($record->objection_reason ?: '-') : '-'),
            'interim_report_due_date' => Column::make('interim_report_due_date')
                ->heading('Interim Report Due Date')
                ->getStateUsing(fn($record) => $record->interim_report_due_date ? \Carbon\Carbon::parse($record->interim_report_due_date)->format('d/m/Y') : '-'),
            'completion_report_due_date' => Column::make('completion_report_due_date')
                ->heading('Completion Report Due Date')
                ->getStateUsing(fn($record) => $record->completion_report_due_date ? \Carbon\Carbon::parse($record->completion_report_due_date)->format('d/m/Y') : '-'),

            // --- Programs Progress Tracking (2) ---
            'status' => Column::make('status')
                ->heading('Status')
                ->getStateUsing(fn($record) => static::formatValue(
                    $record->status instanceof \BackedEnum ? $record->status->value : (string) $record->status
                )),
            'why_pendding' => Column::make('why_pendding')->heading('Reason'),

            // --- In-Kind (13) ---
            'donner_name' => Column::make('donner_name')->heading('Donor Name'),
            'destination' => Column::make('destination')->heading('Destination'),
            'container_order_num' => Column::make('container_order_num')->heading('Container Order No.'),
            'donation_description' => Column::make('donation_description')->heading('Program Description'),
            'shipping' => Column::make('shipping')->heading('Shipping'),
            'handling' => Column::make('handling')->heading('Handling'),
            'tracking_number' => Column::make('tracking_number')->heading('Tracking Number'),
            'valuation' => Column::make('valuation')
                ->heading('Valuation')
                ->getStateUsing(fn($record) => filled($record->valuation) ? '$' . number_format((float) $record->valuation, 2) : '-'),
            'distribution_cost' => Column::make('distribution_cost')
                ->heading('Distribution Cost')
                ->getStateUsing(fn($record) => filled($record->distribution_cost) ? '$' . number_format((float) $record->distribution_cost, 2) : '-'),
            'bill_of_lading' => Column::make('bill_of_lading')->heading('Bill Of Lading'),
            'tracking_link' => Column::make('tracking_link')->heading('Tracking Link'),
            'valuation_link' => Column::make('valuation_link')->heading('Valuation Link'),
            'delivery_confirmation' => Column::make('delivery_confirmation')->heading('Delivery Confirmation'),

            // --- Financial (3) ---
            'donor_cost' => Column::make('donor_cost')
                ->heading('Donor Cost')
                ->getStateUsing(fn($record) => filled($record->donor_cost) ? '$' . number_format((float) $record->donor_cost, 2) : '-'),
            'award_amount' => Column::make('award_amount')
                ->heading('Award Amount')
                ->getStateUsing(fn($record) => filled($record->award_amount) ? '$' . number_format((float) $record->award_amount, 2) : '-'),
            'cost_per_unit' => Column::make('cost_per_unit')
                ->heading('Cost Per Unit')
                ->getStateUsing(fn($record) => filled($record->cost_per_unit) ? '$' . number_format((float) $record->cost_per_unit, 2) : '-'),

            // --- Classification (12) ---
            'category_id' => Column::make('category.name')->heading('Main Category'),
            'sub_category_id' => Column::make('subCategory.name')->heading('Sub Category'),
            'child_category_id' => Column::make('childCategory.name')->heading('Child Category'),
            'project_type' => Column::make('project_type')
                ->heading('Project Type')
                ->getStateUsing(fn($record) => static::formatValue($record->project_type)),
            'program_duration' => Column::make('program_duration')
                ->heading('Program Duration')
                ->getStateUsing(fn($record) => static::formatValue($record->program_duration)),
            'program_for' => Column::make('program_for')
                ->heading('Program For')
                ->getStateUsing(fn($record) => static::formatValue($record->program_for)),
            'donation_category_id' => Column::make('donationCategory.name')->heading('Donation Category'),
            'donation_sub_category_id' => Column::make('donationSubCategory.name')->heading('Donation Sub Category'),
            'donation_child_category_id' => Column::make('donationChildCategory.name')
                ->heading('Donation Child Category')
                ->getStateUsing(function ($record) {
                    if (filled($record->donation_child_category_id) && is_array($record->donation_child_category_id)) {
                        return DonationCategory::whereIn('id', $record->donation_child_category_id)->pluck('name')->implode(', ') ?: '-';
                    }
                    return $record->donationChildCategory?->name ?? '-';
                }),
            'goals' => Column::make('goals.name')
                ->heading('SDG Goals')
                ->getStateUsing(fn($record) => $record->goals?->pluck('name')->implode(', ') ?: '-'),
            'beneficiaryTypes' => Column::make('beneficiaryTypes.name')
                ->heading('Beneficiary Types')
                ->getStateUsing(fn($record) => $record->beneficiaryTypes?->pluck('name')->implode(', ') ?: '-'),
            'sustainability' => Column::make('sustainability')
                ->heading('Sustainability')
                ->getStateUsing(fn($record) => static::formatValue($record->sustainability)),

            // --- Impact (31) ---
            // 'nationality_code' => Column::make('nationality_code')
            //     ->heading('Nationalities')
            //     ->getStateUsing(fn($record) => $record->nationalities?->pluck('nationality_code')->implode(', ') ?: '-'),
            'families_households' => Column::make('families_households')->heading('Families / Households'),
            'individuals' => Column::make('individuals')->heading('Individuals'),
            'total_beneficiaries' => Column::make('total_beneficiaries')->heading('Total Beneficiaries'),
            'boys' => Column::make('boys')->heading('Boys'),
            'girls' => Column::make('girls')->heading('Girls'),
            'total_children' => Column::make('total_children')->heading('Total Children'),
            'adult_male' => Column::make('adult_male')->heading('Adult Male'),
            'adult_female' => Column::make('adult_female')->heading('Adult Female'),
            'total_adults' => Column::make('total_adults')->heading('Total Adults'),
            'elderly_male' => Column::make('elderly_male')->heading('Elderly Male'),
            'elderly_female' => Column::make('elderly_female')->heading('Elderly Female'),
            'total_elderly' => Column::make('total_elderly')->heading('Total Elderly'),
            'disabled_male' => Column::make('disabled_male')->heading('PWSN Male'),
            'disabled_female' => Column::make('disabled_female')->heading('PWSN Female'),
            'total_disabled' => Column::make('total_disabled')->heading('Total PWSN'),
            'meat_protein' => Column::make('meat_protein')->heading('Meat Protein'),
            'food_parcel' => Column::make('food_parcel')->heading('Food Parcel'),
            'calories' => Column::make('calories')->heading('Calories'),
            'meals' => Column::make('meals')->heading('Meals'),
            'wells' => Column::make('wells')->heading('Wells'),
            'water_truck' => Column::make('water_truck')->heading('Water Truck'),
            'water_bottles' => Column::make('water_bottles')->heading('Water Bottles'),
            'liters' => Column::make('liters')->heading('Liters'),
            'consultations' => Column::make('consultations')->heading('Consultations'),
            'surgeries' => Column::make('surgeries')->heading('Surgeries'),
            'trainees' => Column::make('trainees')->heading('Trainees'),
            'shelter' => Column::make('shelter')->heading('Shelter'),
            'mothers_and_newborns' => Column::make('mothers_and_newborns')->heading('Mothers And Newborns'),
            'shelter_displaced' => Column::make('shelter_displaced')->heading('IDPs & Refugees'),
            'orphans' => Column::make('orphans')->heading('Orphans'),
            'animals' => Column::make('animals')->heading('Life Stock'),
            'masjid' => Column::make('masjid')->heading('Mosque'),

            // --- Documentation (4) ---
            'documents_link' => Column::make('documents_link')->heading('Documents Link'),
            'media_link' => Column::make('media_link')->heading('Media Link'),
            'air_link' => Column::make('air_link')->heading('Media Air Link'),
            'program_report_link' => Column::make('program_report_link')->heading('Project Impact Link'),

            // --- General Notes (1) ---
            'notes' => Column::make('notes')->heading('Notes'),
        ];
    }

    /**
     * Helper method to convert snake_case values into sentence case 
     * with only the first letter of the first word capitalized.
     */
    protected static function formatValue(?string $value): string
    {
        if (is_null($value) || trim($value) === '') {
            return '-';
        }

        return ucfirst(strtolower(str_replace('_', ' ', $value)));
    }

    /**
     * Get Column objects filtered by selected keys, preserving selection order.
     * If $selectedKeys is empty, returns all 86 columns.
     */
    public static function make(array $selectedKeys = []): array
    {
        $all = static::all();

        if (empty($selectedKeys)) {
            return array_values($all);
        }

        $filtered = [];
        foreach ($selectedKeys as $key) {
            if (isset($all[$key])) {
                $filtered[] = $all[$key];
            }
        }

        return $filtered;
    }
}