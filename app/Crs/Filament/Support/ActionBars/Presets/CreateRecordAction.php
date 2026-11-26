<?php

namespace App\Crs\Filament\Support\ActionBars\Presets;

use Filament\Actions\Action;

/**
 * Works on List, View and Edit pages (a plain link to the create page),
 * unlike Filament's CreateAction which only fits ListRecords.
 */
final class CreateRecordAction
{
    /**
     * @param  class-string  $resource
     */
    public static function make(string $resource, ?string $label = null, bool $openInNewTab = false): Action
    {
        return Action::make('actionBarCreate')
            ->label($label ?? __('filament-actions::create.single.label', ['label' => $resource::getModelLabel()]))
            ->icon('heroicon-o-folder-plus')
            ->extraAttributes(['class' => 'fi-action-bar-divider-after'])
            ->url(fn(): string => $resource::getUrl('create'))
            ->openUrlInNewTab($openInNewTab)
            ->visible(fn(): bool => $resource::canCreate() && ($openInNewTab || !request()->routeIs($resource::getRouteBaseName() . '.create')));
    }
}
