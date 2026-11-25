<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Grants an Administrator ticks on a staff member, on top of the role
 * ("roles and permissions: click on it if we want to give it to someone",
 * 25 November 2026). An Administrator has them all; a partner login none.
 */
enum StaffPermission: string
{
    // Run reports, save drafts and see the reports you ran.
    case ViewReports = 'reports.view';

    // Make ready reports for everyone and see everyone's report history.
    case ManageReports = 'reports.manage';

    public function label(): string
    {
        return match ($this) {
            self::ViewReports => 'Reports: run reports and save drafts',
            self::ManageReports => 'Reports: make ready reports for everyone and see all history',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $p): array => [$p->value => $p->label()])->all();
    }
}
