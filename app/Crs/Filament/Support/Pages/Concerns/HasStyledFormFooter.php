<?php

namespace App\Crs\Filament\Support\Pages\Concerns;

use Filament\Actions\Action;

trait HasStyledFormFooter
{
    public function areFormActionsSticky(): bool
    {
        return true;
    }

    protected function getFormActions(): array
    {
        $cancel = [];
        $secondary = [];
        $primary = [];

        foreach (parent::getFormActions() as $action) {
            if (! $action instanceof Action) {
                $secondary[] = $action;

                continue;
            }

            switch ($action->getName()) {
                case 'cancel':
                    $cancel[] = $action->outlined()
                        ->icon('heroicon-m-x-mark')
                        ->extraAttributes(['class' => 'fi-ac-cancel'], merge: true);
                    break;
                case 'create':
                case 'save':
                    $primary[] = $action->icon($action->getName() === 'create' ? 'heroicon-m-plus' : 'heroicon-o-check')
                        ->extraAttributes(['class' => 'fi-ac-primary'], merge: true);
                    break;
                case 'createAnother':
                    $secondary[] = $action->extraAttributes(['class' => 'fi-ac-secondary'], merge: true);
                    break;
                default:
                    $secondary[] = $action;
            }
        }

        return [...$cancel, ...$secondary, ...$primary];
    }

    protected function getActionBarFormActions(): array
    {
        return parent::getFormActions();
    }
}
