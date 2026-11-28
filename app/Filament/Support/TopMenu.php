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
use BackedEnum;
use Filament\Pages\Page;
use Filament\Resources\Resource;

/**
 * The menu bar across the top of every screen, laid out as the CRS module
 * menu is (latest CRS, 27 November 2026): a few groups that each open a
 * list, "Explore" and "Add new" first, and the settings a group depends on
 * folded into a section at the bottom of it. The side menu stays as it is.
 *
 * Every entry asks the screen itself whether this person may open it, so
 * the bar never offers what the side menu would hide, and a group with
 * nothing left in it is not shown.
 */
final class TopMenu
{
    /**
     * The entries of each group, in order. An entry is a screen class, or
     * [screen, page, label] for one page of a resource, or [screen, null,
     * null, section] to put it in a folded section.
     *
     * @return array<string, array{icon: string, entries: list<class-string|array{0: class-string, 1: ?string, 2: ?string, 3?: string}>}>
     */
    private static function layout(): array
    {
        return [
            'Projects' => [
                'icon' => 'heroicon-o-wrench-screwdriver',
                'entries' => [
                    [ProjectResource::class, 'index', 'Explore Projects'],
                    [ProjectResource::class, 'create', 'Add New Project'],
                    DonationResource::class,
                    WaitingListEntryResource::class,
                    ImplementerResource::class,
                    ProjectLifecycleWizard::class,
                    // The reference data projects are run against, as the CRS
                    // keeps "Program Settings" under Programs.
                    [StageDurationResource::class, null, null, 'Project Settings'],
                    [SponsorshipItemResource::class, null, null, 'Project Settings'],
                ],
            ],
            'Reports' => [
                'icon' => 'heroicon-o-clipboard-document-list',
                'entries' => [
                    NewReport::class,
                    ReportPresetResource::class,
                    ReportRunResource::class,
                    Performance::class,
                ],
            ],
            'System Settings' => [
                'icon' => 'heroicon-o-cog-6-tooth',
                'entries' => [
                    StaffResource::class,
                ],
            ],
        ];
    }

    /**
     * @return list<array{label: string, icon: string, active: bool, items: list<array{label: string, icon: string|BackedEnum|null, url: string, section: string, active: bool}>}>
     */
    public static function groups(): array
    {
        $groups = [];

        foreach (self::layout() as $label => $group) {
            $items = [];

            foreach ($group['entries'] as $entry) {
                [$screen, $page, $itemLabel, $section] = array_pad((array) $entry, 4, null);

                if ($item = self::item($screen, $page, $itemLabel, $section ?? '')) {
                    $items[] = $item;
                }
            }

            if ($items === []) {
                continue;
            }

            $items = self::markActive($items);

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
        return self::trail()[0] ?? null;
    }

    /**
     * "Projects", "Add New Project": the open group and the entry within
     * it, as the CRS breadcrumb reads "Main Menu / Reports / New Report".
     *
     * @return list<string>
     */
    public static function trail(): array
    {
        foreach (self::groups() as $group) {
            foreach ($group['items'] as $item) {
                if ($item['active']) {
                    return [$group['label'], $item['label']];
                }
            }
        }

        return [];
    }

    /**
     * @param  class-string  $screen
     * @return array{label: string, icon: string|BackedEnum|null, url: string, section: string, active: bool, pattern: string}|null
     */
    private static function item(string $screen, ?string $page, ?string $label, string $section): ?array
    {
        if (! $screen::canAccess()) {
            return null;
        }

        if (is_subclass_of($screen, Resource::class)) {
            $page ??= 'index';

            if ($page === 'create' && ! $screen::canCreate()) {
                return null;
            }

            return [
                'label' => $label ?? $screen::getNavigationLabel(),
                'icon' => $page === 'create' ? 'heroicon-o-plus-circle' : $screen::getNavigationIcon(),
                'url' => $screen::getUrl($page),
                'section' => $section,
                'active' => false,
                // The list entry stands for every page of the screen (a
                // record, its edit form); "Add new" only for its own page.
                'pattern' => $page === 'index'
                    ? $screen::getRouteBaseName().'.*'
                    : $screen::getRouteBaseName().'.'.$page,
            ];
        }

        /** @var class-string<Page> $screen */
        return [
            'label' => $label ?? $screen::getNavigationLabel(),
            'icon' => $screen::getNavigationIcon(),
            'url' => $screen::getUrl(),
            'section' => $section,
            'active' => false,
            'pattern' => $screen::getRouteName(),
        ];
    }

    /**
     * Exactly one entry is lit: an exact page first ("Add New Project"),
     * then the screen-wide one ("Explore Projects").
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array{label: string, icon: string|BackedEnum|null, url: string, section: string, active: bool}>
     */
    private static function markActive(array $items): array
    {
        $matches = array_filter($items, fn (array $item): bool => request()->routeIs($item['pattern']));

        uasort($matches, fn (array $a, array $b): int => str_ends_with($a['pattern'], '*') <=> str_ends_with($b['pattern'], '*'));

        $active = array_key_first($matches);

        foreach ($items as $key => $item) {
            $items[$key]['active'] = $key === $active;
            unset($items[$key]['pattern']);
        }

        return $items;
    }
}
