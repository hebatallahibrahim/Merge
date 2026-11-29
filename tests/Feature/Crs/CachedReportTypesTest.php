<?php

declare(strict_types=1);

namespace Tests\Feature\Crs;

use App\Crs\Models\SavedReportType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The CRS report form caches its saved report types. Laravel 13 reads back
 * only the classes config/cache.php allows, so the report broke on its
 * second load on the merge test copy (29 November 2026).
 */
class CachedReportTypesTest extends TestCase
{
    use RefreshDatabase;

    public function test_saved_report_types_come_back_from_the_cache_whole(): void
    {
        $store = Cache::store('database');
        $store->put('active_saved_report_types_1', new Collection([new SavedReportType(['name' => 'Quarterly'])]), 60);

        $back = $store->get('active_saved_report_types_1');

        $this->assertInstanceOf(Collection::class, $back);
        $this->assertInstanceOf(SavedReportType::class, $back->first());
        $this->assertSame('Quarterly', $back->first()->name);
    }

    public function test_other_objects_are_still_refused(): void
    {
        $store = Cache::store('database');
        $store->put('something_else', new \ArrayObject([1]), 60);

        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $store->get('something_else'));
    }
}
