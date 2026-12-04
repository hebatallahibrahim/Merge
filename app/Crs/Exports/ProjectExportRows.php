<?php

namespace App\Crs\Exports;

use App\Crs\Models\DonationCategory;
use App\Crs\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use pxlrbt\FilamentExcel\Exports\Formatters\Formatter;

class ProjectExportRows
{
    private const RELATIONS = [
        'partner' => 'partner',
        'category_id' => 'category',
        'sub_category_id' => 'subCategory',
        'child_category_id' => 'childCategory',
        'donation_category_id' => 'donationCategory',
        'donation_sub_category_id' => 'donationSubCategory',
        'goals' => 'goals',
        'beneficiaryTypes' => 'beneficiaryTypes',
    ];

    public static function eagerLoad(Builder $query, array $columns): Builder
    {
        return $query->with(array_values(array_intersect_key(self::RELATIONS, $columns)));
    }

    public static function mapper(array $columns, Collection $projects): \Closure
    {
        $donationNames = [];
        if (isset($columns['donation_child_category_id'])) {
            $ids = $projects->flatMap(fn (Project $project) => $project->donationChildCategoryIds())->unique()->values();
            if ($ids->isNotEmpty()) {
                $donationNames = DonationCategory::whereIn('id', $ids)->pluck('name', 'id')->all();
            }
        }
        $readers = [];
        foreach ($columns as $field => $column) {
            if ($field === 'donation_child_category_id') {
                $readers[$field] = function (Project $project) use ($donationNames): string {
                    $names = array_intersect_key($donationNames, array_flip($project->donationChildCategoryIds()));
                    sort($names, SORT_REGULAR);

                    return implode(', ', $names) ?: '-';
                };
                continue;
            }
            $readers[$field] = $column->getStateUsing?->getClosure()
                ?? fn (Project $project) => data_get($project, $column->getName());
        }

        return static function (Project $project) use ($readers): array {
            $row = [];
            foreach ($readers as $field => $read) {
                $value = $read($project);
                $row[$field] = match (true) {
                    is_bool($value) => (int) $value,
                    is_scalar($value), $value === null => $value,
                    default => app(Formatter::class)->format($value),
                };
            }

            return $row;
        };
    }
}
