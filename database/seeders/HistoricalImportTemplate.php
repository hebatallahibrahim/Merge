<?php

declare(strict_types=1);

namespace Database\Seeders;

/**
 * Column definitions for the historical import.
 *
 * Kept in one place so the template file, the importer and the
 * documentation cannot drift apart.
 */
class HistoricalImportTemplate
{
    public const PROJECTS = [
        'project_id' => 'Project ID (leave blank to generate)',
        'country' => 'Country *',
        'region' => 'Region',
        'well_type' => 'Project type *',
        'village' => 'Village',
        'partner' => 'Partner',
        'status' => 'Stage *',
        'contracted_amount' => 'Cost (USD)',
        'amount_received' => 'Funds received (USD)',
        'actual_depth' => 'Actual depth (m)',
        'completed_at' => 'Completion date',
        'closed_at' => 'Closed on',
        'donor_name' => 'Donor name',
        'dedication' => 'Dedication',
        'note' => 'Note',
    ];

    public const PAYMENTS = [
        'project_id' => 'Project ID *',
        'direction' => 'Direction *',
        'amount' => 'Amount (USD) *',
        'installment_percentage' => 'Installment %',
        'occurred_at' => 'Date *',
        'note' => 'Note',
    ];

    public const ENGINEERING = [
        'project_id' => 'Project ID *',
        'stage' => 'Stage *',
        'status' => 'Status *',
        'completed_at' => 'Completed on',
        'approved_by' => 'Approved by',
        'note' => 'Note',
    ];

    public const DOCUMENTS = [
        'project_id' => 'Project ID *',
        'stage' => 'Stage (blank for whole project)',
        'title' => 'Title *',
        'type' => 'Type *',
        'url' => 'Link',
        'document_date' => 'Dated',
        'note' => 'Note',
    ];
}
