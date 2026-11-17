<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The team works in Cairo: a step taken there just after midnight must be
 * dated that day, not the day before as UTC had it.
 */
class TimezoneTest extends TestCase
{
    public function test_today_is_cairo_today(): void
    {
        $this->assertSame('Africa/Cairo', config('app.timezone'));

        // 23:48 UTC on 26 October is 02:48 on 27 October in Cairo (summer time).
        Carbon::setTestNow(Carbon::parse('2026-10-26 23:48:00', 'UTC'));

        $this->assertSame('2026-10-27', now()->toDateString());

        Carbon::setTestNow();
    }
}
