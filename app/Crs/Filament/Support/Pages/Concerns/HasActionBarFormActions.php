<?php

namespace App\Crs\Filament\Support\Pages\Concerns;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;

trait HasActionBarFormActions
{
    use HasPageChrome {
        getHeaderActions as protected getActionBarHeaderActions;
    }

    protected function getHeaderActions(): array
    {
        $formActions = $this->getActionBarFormActions();

        foreach ($formActions as $action) {
            if ($action instanceof Action) {
                $action->keyBindings([]);

                if ($action->canSubmitForm()) {
                    $action->formId('form');

                    if (! $action->hasIcon()) {
                        $action->icon('heroicon-o-check');
                    }
                } elseif ($action->getName() === 'cancel' && ! $action->hasIcon()) {
                    $action->icon('heroicon-o-x-circle');
                }
            }
        }

        $pageActions = $this->getActionBarHeaderActions();

        return [
            ...array_filter($pageActions, fn ($action): bool => ! $action instanceof DeleteAction),
            ...$formActions,
            ...array_filter($pageActions, fn ($action): bool => $action instanceof DeleteAction),
        ];
    }

    protected function getActionBarFormActions(): array
    {
        return $this->getFormActions();
    }
}
