<?php

namespace App\Crs\Filament\Resources\ProjectResource\Pages;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Enums\ProjectSubPhase;
use App\Crs\Filament\Resources\ProjectResource;
use App\Crs\Filament\Support\ActionBars\ResourceActionBar;
use App\Crs\Filament\Support\Pages\Concerns\HasActionBarFormActions;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Filament\Traits\HasSuccessModal;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class CreateProject extends CreateRecord
{
    use HasCustomBreadcrumbs;
    use HasActionBarFormActions;
    use HasSuccessModal;
    use Concerns\BuildsProjectDraft;

    protected static ?string $breadcrumb = 'Add New Project';

    public static bool $formActionsAreSticky = true;

    public ?string $heading = 'Add New Project';

    protected static string $resource = ProjectResource::class;

    #[Locked]
    public bool $projectImpactReady = false;

    public function loadProjectImpactFields(): void
    {
        if ($this->projectImpactReady) {
            $this->skipRender();

            return;
        }

        $this->projectImpactReady = true;
        $this->form->getComponent(
            fn ($component): bool => $component instanceof Repeater && $component->getName() === 'Projects nationalities',
            withActions: false,
        )?->partiallyRender();
    }

    protected function onValidationError(ValidationException $exception): void
    {
        foreach (array_keys($exception->errors()) as $field) {
            if (str_starts_with($field, 'data.Projects nationalities.')) {
                $this->projectImpactReady = true;

                break;
            }
        }

        parent::onValidationError($exception);
    }


    public function getSuccessModalSubtitle(): string
    {
        return 'You can view it from projects tab';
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
        if (!ProjectResource::canEditProgress() || blank($data['status'] ?? null)) {
            $data['status'] = ProjectStatus::PreApproval;
            $data['sub_phase'] = ProjectSubPhase::RegistrationIntake;
        }

        return $data;
    }

    protected function actionBar(): ?ResourceActionBar
    {
        return ProjectResource::newProgramActionBar(openInNewTab: true);
    }
}
