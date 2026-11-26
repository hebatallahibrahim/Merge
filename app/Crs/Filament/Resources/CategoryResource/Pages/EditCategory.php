<?php

namespace App\Crs\Filament\Resources\CategoryResource\Pages;

use Filament\Actions\DeleteAction;
use App\Crs\Filament\Resources\CategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCategory extends EditRecord
{
    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action) {
                    if ($this->record->isInUse()) { // BUG-007
                        \Filament\Notifications\Notification::make()
                            ->title('This category is used by projects and cannot be deleted.')
                            ->danger()->send();
                        $action->cancel();
                    }
                }),
        ];
    }
}
