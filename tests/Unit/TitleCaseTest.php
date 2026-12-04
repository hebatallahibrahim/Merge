<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\TitleCase;
use PHPUnit\Framework\TestCase;

/** Labels in Title Case (client, 4 December 2026). */
class TitleCaseTest extends TestCase
{
    public function test_words_start_with_capitals_and_joining_words_stay_small(): void
    {
        $this->assertSame('Adjust Funds Received', TitleCase::of('Adjust funds received'));
        $this->assertSame('Record Payment to the Partner', TitleCase::of('Record payment to the partner'));
        $this->assertSame('Follow-Up Due', TitleCase::of('Follow-up due'));
        $this->assertSame('Checked By', TitleCase::of('Checked by'));
    }

    public function test_acronyms_units_and_capitals_written_on_purpose_are_kept(): void
    {
        $this->assertSame('Project ID', TitleCase::of('Project id'));
        $this->assertSame('Actual Depth (m)', TitleCase::of('Actual depth (m)'));
        $this->assertSame('Returned to In Progress', TitleCase::of('Returned to In Progress'));
        $this->assertSame('70% Funded', TitleCase::of('70% funded'));
    }

    public function test_a_label_running_on_into_a_name_keeps_its_space(): void
    {
        $this->assertSame('Email Sent to ', TitleCase::of('Email sent to '));
    }
}
