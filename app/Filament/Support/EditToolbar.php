<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Save and Undo on the toolbar of an edit page, as the CRS screens have
 * them (26 November 2026: "where are edit, save and undo?"). The buttons
 * under the form stay; these are the same save, within reach at the top.
 *
 * Undo puts back what was last saved and keeps the page open.
 */
trait EditToolbar
{
    /** @return list<Action> */
    protected function editToolbarActions(): array
    {
        return [
            Action::make('saveChanges')
                ->label('Save')
                ->icon('heroicon-o-check-circle')
                ->action(fn () => $this->save()),

            Action::make('undoChanges')
                ->label('Undo')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('gray')
                ->action(function (): void {
                    $this->fillForm();

                    Notification::make()->title('Changes undone')->body('The form shows what was last saved.')->send();
                }),
        ];
    }

    protected function getHeaderActions(): array
    {
        return $this->editToolbarActions();
    }
}
