<?php

namespace App\Crs\Filament\Support\Navigation;

use BackedEnum;
use Closure;
use Illuminate\Support\Str;

/**
 * One entry inside a module dropdown (e.g. "Explore Projects").
 *
 * Built from a Filament Resource / Page so that URL, authorization
 * (canAccess) and active-route patterns all come from Filament itself.
 */
final class ModuleItem
{
    protected string $label = '';

    protected string | BackedEnum | null $icon = null;

    protected string | Closure | null $url = null;

    /** @var array<string> route-name patterns that mark THIS item as active */
    protected array $itemPatterns = [];

    /** @var array<string> route-name patterns that mark the whole MODULE as active */
    protected array $modulePatterns = [];

    protected ?Closure $activeWhen = null;

    protected ?Closure $visibleWhen = null;

    protected string $section = '';

    public function section(string $section): static
    {
        $this->section = $section;

        return $this;
    }

    public function getSection(): string
    {
        return $this->section;
    }

    /** @var class-string|null */
    protected ?string $class = null;

    public static function make(string $label): static
    {
        return (new static)->label($label);
    }

    /**
     * @param  class-string  $resource  A Filament Resource class
     * @param  string  $page  'index' | 'create' | any registered resource page
     */
    public static function resource(string $resource, string $page = 'index', ?string $label = null): static
    {
        $item = new static;
        $item->class = $resource;
        $item->label = $label ?? $resource::getNavigationLabel();
        $item->icon = $resource::getNavigationIcon();
        $item->url = fn (): string => $resource::getUrl($page);

        $base = $resource::getRouteBaseName();
        $item->modulePatterns = [$base . '.*'];
        $item->itemPatterns = $page === 'index'
            ? [$base . '.index', $base . '.view', $base . '.edit']
            : [$base . '.' . $page];

        return $item;
    }

    /**
     * @param  class-string  $page  A Filament Page class
     */
    public static function page(string $page, ?string $label = null): static
    {
        $item = new static;
        $item->class = $page;
        $item->label = $label ?? $page::getNavigationLabel();
        $item->icon = $page::getNavigationIcon();
        $item->url = fn (): string => $page::getUrl();

        $pattern = $page::getNavigationItemActiveRoutePattern();
        $item->modulePatterns = $item->itemPatterns = (array) $pattern;

        return $item;
    }

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function icon(string | BackedEnum | null $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    public function url(string | Closure $url): static
    {
        $this->url = $url;

        return $this;
    }

    /** Override "is this item active?" (e.g. for ?activeTab=drafts items). Wins over route patterns. */
    public function activeWhen(Closure $callback): static
    {
        $this->activeWhen = $callback;

        return $this;
    }

    /** Extra visibility rule, ANDed with the Resource/Page canAccess() check. */
    public function visibleWhen(Closure $callback): static
    {
        $this->visibleWhen = $callback;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getIcon(): string | BackedEnum | null
    {
        return $this->icon;
    }

    public function getUrl(): string
    {
        return value($this->url) ?? '#';
    }

    public function hasExplicitActiveRule(): bool
    {
        return $this->activeWhen !== null;
    }

    public function isActive(?string $routeName): bool
    {
        if ($this->activeWhen) {
            return (bool) ($this->activeWhen)();
        }

        return $routeName !== null && Str::is($this->itemPatterns, $routeName);
    }

    public function belongsToRoute(?string $routeName): bool
    {
        return $routeName !== null && Str::is($this->modulePatterns, $routeName);
    }

    /**
     * UI visibility only. The real protection stays in Filament policies / canAccess()
     * on the route itself.
     */
    public function isVisible(): bool
    {
        if ($this->class !== null && ! $this->class::canAccess()) {
            return false;
        }

        return $this->visibleWhen ? (bool) ($this->visibleWhen)() : true;
    }
}
