<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Filament\Pages\Performance;
use App\Filament\Pages\ProjectLifecycleWizard;
use App\Filament\Pages\Reports\NewReport;
use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Resources\Implementers\ImplementerResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\ReportPresets\ReportPresetResource;
use App\Filament\Resources\ReportRuns\ReportRunResource;
use App\Filament\Resources\SponsorshipItems\SponsorshipItemResource;
use App\Filament\Resources\Staff\StaffResource;
use App\Filament\Resources\StageDurations\StageDurationResource;
use App\Filament\Resources\WaitingList\WaitingListEntryResource;
use Filament\Pages\Page;
use Filament\Resources\Resource;

/**
 * The menu bar across the top of every screen, in the CRS dashboard's
 * style (the client's design of 24 November 2026): a few groups that each
 * open a list. The side menu stays as it is.
 *
 * Every entry asks the screen itself whether this person may open it, so
 * the bar never offers what the side menu would hide, and a group with
 * nothing left in it is not shown.
 */
final class TopMenu
{
    /**
     * The screens in each group, in order.
     *
     * @return array<string, array{icon: string, screens: list<class-string<resource>|class-string<Page>>}>
     */
    private static function layout(): array
    {
        return [
            'Projects' => [
                'icon' => 'heroicon-o-wrench-screwdriver',
                'screens' => [
                    ProjectResource::class,
                    DonationResource::class,
                    WaitingListEntryResource::class,
                    ImplementerResource::class,
                    ProjectLifecycleWizard::class,
                ],
            ],
            'Reports' => [
                'icon' => 'heroicon-o-clipboard-document-list',
                'screens' => [
                    NewReport::class,
                    ReportPresetResource::class,
                    ReportRunResource::class,
                    Performance::class,
                ],
            ],
            'System Settings' => [
                'icon' => 'heroicon-o-cog-6-tooth',
                'screens' => [
                    SponsorshipItemResource::class,
                    StageDurationResource::class,
                    StaffResource::class,
                ],
            ],
        ];
    }

    /**
     * @return list<array{label: string, icon: string, active: bool, items: list<array{label: string, icon: string|BackedEnum|null, url: string, active: bool}>}>
     */
    public static function groups(): array
    {
        $groups = [];

        foreach (self::layout() as $label => $group) {
            $items = [];

            foreach ($group['screens'] as $screen) {
                if ($item = self::item($screen)) {
                    $items[] = $item;
                }
            }

            if ($items === []) {
                continue;
            }

            $groups[] = [
                'label' => $label,
                'icon' => $group['icon'],
                'active' => in_array(true, array_column($items, 'active'), true),
                'items' => $items,
            ];
        }

        return $groups;
    }

    /**
     * The open group's name, for the "Main menu / ..." trail.
     */
    public static function activeGroup(): ?string
    {
        foreach (self::groups() as $group) {
            if ($group['active']) {
                return $group['label'];
            }
        }

        return null;
    }

    /**
     * @param  class-string<resource>|class-string<Page>  $screen
     * @return array{label: string, icon: string|BackedEnum|null, url: string, active: bool}|null
     */
    private static function item(string $screen): ?array
    {
        if (! $screen::canAccess()) {
            return null;
        }

        if (is_subclass_of($screen, Resource::class)) {
            return [
                'label' => $screen::getNavigationLabel(),
                'icon' => $screen::getNavigationIcon(),
                'url' => $screen::getUrl(),
                // Any of the screen's pages: the list, a record, a form.
                'active' => request()->routeIs($screen::getRouteBaseName().'.*'),
            ];
        }

        return [
            'label' => $screen::getNavigationLabel(),
            'icon' => $screen::getNavigationIcon(),
            'url' => $screen::getUrl(),
            'active' => request()->routeIs($screen::getRouteName()),
        ];
    }
}
