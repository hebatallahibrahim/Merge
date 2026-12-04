<?php

namespace App\Crs\Support;

class ProgramFormChoices
{
    private const OPTIONS = [
        'donate_type' => [
            'Cash' => 'Cash',
            'In_kind' => 'In-kind',
        ],
        'office' => [
            'Head_office' => 'Head office',
            'hub_lnternational' => 'International hub',
            'Turkey_office' => 'Turkey Office',
            'Kenya_office' => 'Kenya Office',
            'Somalia_office' => 'Somalia Office',
            'Pakistan_office' => 'Pakistan Office',
            'Jordan_office' => 'Jordan Office',
            'Lebanon_office' => 'Lebanon Office',
            'palestine_office' => 'palestine Office',
        ],
        'region' => [
            'north_africa' => 'North Africa',
            'east_africa' => 'East Africa',
            'central_africa' => 'Central Africa',
            'south_africa' => 'South Africa',
            'west_africa' => 'West Africa',
            'middle_east' => 'Middle East',
            'south_asia' => 'South Asia',
            'central_asia' => 'Central Asia',
            'east_asia' => 'East Asia',
            'southeast_asia' => 'Southeast Asia',
            'europe' => 'Europe',
            'north_america' => 'North America',
            'south_america' => 'South America',
            'oceania' => 'Oceania',
        ],
        'project_type' => [
            'planned' => 'Planned',
            'Emergency' => 'Emergency',
        ],
        'program_duration' => [
            'open_ended' => 'Open-ended',
            'closed_ended' => 'Closed-ended',
        ],
        'program_for' => [
            'donor_driven' => 'Donor-driven',
            'needs_driven' => 'Needs-driven',
        ],
        'sustainability' => [
            'Standard_Humanitarian_Response' => 'Standard Humanitarian Response',
            'Sustainable_Development' => 'Sustainable Development',
        ],
    ];

    public static function for(string $field): array
    {
        return self::OPTIONS[$field] ?? [];
    }
}
