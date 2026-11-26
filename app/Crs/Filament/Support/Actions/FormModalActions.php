<?php

namespace App\Crs\Filament\Support\Actions;

use Filament\Actions\Action;
use Filament\Support\Enums\Alignment;

final class FormModalActions
{
    /**
     * @template T of Action
     * @param  T  $action
     * @return T
     */
    public static function forCreate(Action $action): Action
    {
        return self::configure($action, 'Create', 'heroicon-m-plus');
    }

    /**
     * @template T of Action
     * @param  T  $action
     * @return T
     */
    public static function forEdit(Action $action): Action
    {
        return self::configure($action, 'Save', 'heroicon-m-bookmark');
    }

    /**
     * @template T of Action
     * @param  T  $action
     * @return T
     */
    private static function configure(Action $action, string $label, string $icon): Action
    {
        return $action
            ->modalFooterActionsAlignment(Alignment::Start)
            ->modalCancelAction(fn (Action $action): Action => $action
                ->label('Cancel')
                ->icon('heroicon-m-x-circle')
                ->extraAttributes(['class' => 'min-w-0 flex-1 justify-center bg-[#FFFCED] text-[#856800]'], merge: true))
            ->modalSubmitAction(fn (Action $action): Action => $action
                ->label($label)
                ->icon($icon)
                ->color('primary')
                ->extraAttributes(['class' => 'min-w-0 flex-1 justify-center'], merge: true))
            ->modalFooterActions(fn (Action $action): array => array_values(array_filter([
                $action->getModalCancelAction(),
                ...$action->getExtraModalFooterActions(),
                $action->getModalSubmitAction(),
            ])));
    }
}
