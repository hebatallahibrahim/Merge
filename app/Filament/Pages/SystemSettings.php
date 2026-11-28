<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Resources\SponsorshipItems\SponsorshipItemResource;
use App\Filament\Resources\Staff\StaffResource;
use App\Filament\Resources\StageDurations\StageDurationResource;
use Filament\Actions\Action;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * One "System Settings" entry at the foot of the side menu, holding the
 * settings screens as they were (client's menu order, 28 November 2026:
 * Welcome, Projects, Donations, Partners, Waiting List, Performance,
 * Lifecycle Wizard, System Settings). The top menu's System Settings list
 * opens the same screens.
 */
class SystemSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'System Settings';

    protected static ?string $title = 'System Settings';

    protected static ?string $slug = 'system-settings';

    protected static ?int $navigationSort = 100;

    /**
     * The screens it holds, in the top menu's order, with what each is for.
     *
     * @return array<class-string<resource>, string>
     */
    public static function screens(): array
    {
        return [
            SponsorshipItemResource::class => 'The donation form catalogue: which project each kind of gift opens.',
            StageDurationResource::class => 'How long each stage should take, for target dates and overdue alerts.',
            StaffResource::class => 'Staff accounts and their roles. Administrators only.',
        ];
    }

    /** Only for people who may open at least one of the screens. */
    public static function canAccess(): bool
    {
        foreach (array_keys(self::screens()) as $screen) {
            if ($screen::canAccess()) {
                return true;
            }
        }

        return false;
    }

    /** Lit while any of its screens is open, as the menu has no entry for them. */
    public static function getNavigationItems(): array
    {
        return array_map(
            fn (NavigationItem $item): NavigationItem => $item->isActiveWhen(function (): bool {
                if (request()->routeIs(static::getRouteName())) {
                    return true;
                }

                foreach (array_keys(self::screens()) as $screen) {
                    if (request()->routeIs($screen::getRouteBaseName().'.*')) {
                        return true;
                    }
                }

                return false;
            }),
            parent::getNavigationItems(),
        );
    }

    public function content(Schema $schema): Schema
    {
        $sections = [];

        foreach (self::screens() as $screen => $purpose) {
            if (! $screen::canAccess()) {
                continue;
            }

            $sections[] = Section::make($screen::getNavigationLabel())
                ->icon($screen::getNavigationIcon())
                ->description($purpose)
                ->headerActions([
                    Action::make('open'.class_basename($screen))
                        ->label('Open')
                        ->url($screen::getUrl()),
                ]);
        }

        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 3])->schema($sections),
        ]);
    }
}
