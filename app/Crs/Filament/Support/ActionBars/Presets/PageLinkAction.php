<?php

namespace App\Crs\Filament\Support\ActionBars\Presets;

use Filament\Actions\Action;

final class PageLinkAction
{
    public static function make(string $name, string $destination, string $label, string $icon): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->url(fn (): string => $destination::getUrl())
            ->visible(fn (): bool => $destination::canAccess());
    }
}
