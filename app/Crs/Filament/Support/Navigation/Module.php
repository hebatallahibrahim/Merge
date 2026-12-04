<?php

namespace App\Crs\Filament\Support\Navigation;

use BackedEnum;

/**
 * A top-level module in the topbar (Projects, Reports, System Settings).
 */
final class Module
{
    protected string | BackedEnum | null $icon = null;

    /** @var array<ModuleItem> */
    protected array $items = [];

    /** @var array<ModuleItem>|null */
    protected ?array $visibleItems = null;

    final public function __construct(
        protected string $key,
        protected string $label,
    ) {}

    public static function make(string $key, string $label): static
    {
        return new static($key, $label);
    }

    public function icon(string | BackedEnum | null $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /** @param  array<ModuleItem>  $items */
    public function items(array $items): static
    {
        $this->items = $items;
        $this->visibleItems = null;

        return $this;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getIcon(): string | BackedEnum | null
    {
        return $this->icon;
    }

    /** @return array<ModuleItem> items the current user may see */
    public function getVisibleItems(): array
    {
        return $this->visibleItems ??= array_values(array_filter($this->items, fn (ModuleItem $item) => $item->isVisible()));
    }

    /** A module with no visible items is not shown at all. */
    public function isVisible(): bool
    {
        return $this->getVisibleItems() !== [];
    }

    public function getLandingUrl(): ?string
    {
        return $this->getVisibleItems()[0]?->getUrl() ?? null;
    }

    /** Derived from the current route on every request — no client-side state. */
    public function isActive(?string $routeName): bool
    {
        foreach ($this->getVisibleItems() as $item) {
            if ($item->belongsToRoute($routeName) || $item->isActive($routeName)) {
                return true;
            }
        }

        return false;
    }

    /** Exactly one item is highlighted: explicit rules first, then first route match. */
    public function getActiveItem(?string $routeName): ?ModuleItem
    {
        $items = $this->getVisibleItems();

        foreach ($items as $item) {
            if ($item->hasExplicitActiveRule() && $item->isActive($routeName)) {
                return $item;
            }
        }

        foreach ($items as $item) {
            if (! $item->hasExplicitActiveRule() && $item->isActive($routeName)) {
                return $item;
            }
        }

        return null;
    }
}
