<?php

namespace App\Crs\Filament\Resources\ProjectResource\Pages;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Filament\Resources\ProjectResource;
use App\Crs\Filament\Support\ActionBars\ResourceActionBar;
use App\Crs\Filament\Support\Pages\Concerns\HasActionBarFormActions;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Filament\Traits\HasSuccessModal;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateProject extends CreateRecord
{
    use HasCustomBreadcrumbs;
    use HasActionBarFormActions;
    use HasSuccessModal;
    use Concerns\BuildsProjectDraft;

    protected static ?string $breadcrumb = 'Add New Program';

    public static bool $formActionsAreSticky = true;

    public ?string $heading = 'Add New Program';

    protected static string $resource = ProjectResource::class;


    public function getSuccessModalSubtitle(): string
    {
        return 'You can view it from programs tab';
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCancelFormAction()
                ->label('Cancel')
                ->icon('heroicon-m-x-mark')
                ->outlined()
                ->extraAttributes(['class' => 'fi-ac-cancel']),
            $this->getSaveDraftAction()
                ->label('Save As Draft')
                ->extraAttributes(['class' => 'fi-ac-secondary']),
            $this->getCreateFormAction()
                ->label('Create Project')
                ->icon('heroicon-m-plus')
                ->extraAttributes(['class' => 'fi-ac-primary']),
        ];
    }

    protected function getActionBarFormActions(): array
    {
        return [
            $this->getCreateFormAction()->label('Save')->icon('heroicon-o-check'),
            $this->getSaveDraftAction(),
            $this->getCancelFormAction()->label('Cancel')->icon('heroicon-o-x-circle')->color('danger'),
        ];
    }

    protected function getSaveDraftAction(): Action
    {
        return Action::make('saveDraft')
            ->label('Save as Draft')
            ->icon('heroicon-o-bookmark')
            ->action(function () {
                $draftData = $this->prepareDraftData($this->editableDraftState());

                $this->record = static::getModel()::create($draftData);

                if (!$this->record || !$this->record->exists) {
                    Notification::make()
                        ->title('Failed to save draft')
                        ->danger()
                        ->send();

                    return;
                }

            $this->saveDraftRelationships(); // keep goals / beneficiary types / nationalities (BUG-010)

                $this->getCreatedNotification()?->send();

                $this->redirect(ProjectResource::getUrl('drafts'));
            })
            ->requiresConfirmation()
            ->modalIcon(false) // Removes the small rectangle/icon container
            ->modalHeading(false) // Clears native heading
            ->modalDescription(false) // Clears native description
            ->modalSubmitActionLabel('Yes, Save')
            ->modalCancelActionLabel('No, Cancel')
            ->modalSubmitAction(
                fn($action) => $action
                    ->color('warning')
                    ->icon('heroicon-o-bookmark')
            )
            ->modalCancelAction(
                fn($action) => $action
                    ->extraAttributes([
                        'class' => 'bg-[#FFFDF0] text-[#856C19] hover:bg-[#FFF9DB] border border-[#FDE68A]'
                    ])
            )
            ->modalContent(view('crs.filament.modals.draft-confirmation'));
    }

    /**
     * Roles that may not choose a status (Data Entry, Compliance) always create
     * projects as Pre-Approval; the posted value is ignored (BUG-014).
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (!auth()->user()?->hasAnyRole(['super_admin', 'admin']) || blank($data['status'] ?? null)) {
            $data['status'] = ProjectStatus::PreApproval;
        }

        return $data;
    }

    protected function actionBar(): ?ResourceActionBar
    {
        return ProjectResource::newProgramActionBar(openInNewTab: true);
    }
}
