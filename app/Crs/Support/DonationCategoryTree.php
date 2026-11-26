<?php

namespace App\Crs\Support;

use App\Crs\Models\DonationCategory;

final class DonationCategoryTree extends CategoryTree
{
    protected const MODEL = DonationCategory::class;
    protected const CACHE_NAMESPACE = 'donation_category_tree.v1';
    protected const HAS_CODE = false;
    protected const LEVEL_LABELS = [1 => 'Donation category', 2 => 'Sub-category', 3 => 'Child category'];
}
