<?php

namespace App\Crs\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportHistory extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'filters',
        'selected_columns',
        'results_count',
    ];

    protected $casts = [
        'filters' => 'array',
        'selected_columns' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getFormattedFiltersAttribute(): string
    {
        $state = $this->filters ?? [];
        if (empty($state)) {
            return '<span class="text-gray-400 italic text-xs">No filters</span>';
        }

        static $categories = null;
        static $donationCategories = null;

        if ($categories === null) {
            $categories = Category::pluck('name', 'id')->toArray();
        }
        if ($donationCategories === null) {
            $donationCategories = DonationCategory::pluck('name', 'id')->toArray();
        }

        $badges = [];
        foreach ($state as $key => $value) {
            if (is_null($value) || $value === '') {
                continue;
            }

            $label = str($key)->headline();

            if ($key === 'category_id') {
                $value = $categories[$value] ?? $value;
                $label = 'Category';
            } elseif ($key === 'donation_category_id') {
                $value = $donationCategories[$value] ?? $value;
                $label = 'Donation Cat';
            } elseif (in_array($key, ['status', 'donate_type', 'office', 'project_type'])) {
                $value = str($value)->headline();
            }

            // Compact pill badge markup
            $badges[] = '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300 border border-gray-200 dark:border-gray-700 whitespace-nowrap">'
                . '<span class="text-gray-400 dark:text-gray-500 font-normal">' . $label . ':</span> '
                . '<span class="font-semibold">' . $value . '</span>'
                . '</span>';
        }

        // Wrapped in a constrained flex box with max-height so it never blows up the row height
        return '<div class="flex flex-wrap gap-1 max-h-20 overflow-y-auto py-1 pr-1 custom-scrollbar">' . implode('', $badges) . '</div>';
    }
}
