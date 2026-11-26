<?php

namespace App\Crs\Filament\Resources\ProjectResource\Pages;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Filament\Support\Pages\Concerns\HasActionBarFormActions;
use App\Crs\Filament\Resources\ProjectResource;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Models\User;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class EditProject extends EditRecord
{
    use HasActionBarFormActions;
    use HasCustomBreadcrumbs;
    use Concerns\BuildsProjectDraft;
    protected static string $resource = ProjectResource::class;
    public static bool $formActionsAreSticky = true;
    protected bool $objectionChanged = false;


    protected function getActions(): array
    {
        return [
            DeleteAction::make()->icon('heroicon-o-trash'),
        ];
    }

    /**
     * Status rules on a normal "Save Changes" (BUG-014):
     *  - roles that may not change status keep the current status (posted value ignored);
     *  - a draft that is saved normally is published as Pre-Approval, so Data Entry
     *    users can finish their own drafts.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        // ---- status (your existing logic, unchanged) ----
        $canChangeStatus = auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;

        if (!$canChangeStatus) {
            $data['status'] = $this->record->status;
        }

        $status = $data['status'] ?? null;
        if ($status === ProjectStatus::Draft || $status === ProjectStatus::Draft->value || blank($status)) {
            $data['status'] = ProjectStatus::PreApproval;
        }

        // ---- objection (new) ----
        // $isCompliance = auth()->user()?->hasRole('compliance_manager') ?? false;

        // if (!$isCompliance) {
        //     // only the compliance manager can change these, whatever the request contains
        //     unset($data['objection'], $data['objection_reason']);

        //     return $data;
        // }

        $newObjection = (bool) ($data['objection'] ?? false);
        $newReason = $newObjection ? trim((string) ($data['objection_reason'] ?? '')) : null;

        $this->objectionChanged =
            $newObjection !== (bool) $this->record->objection
            || $newReason !== ($this->record->objection_reason ?: null);

        $data['objection'] = $newObjection;
        $data['objection_reason'] = $newReason;

        return $data;
    }

    protected function afterSave(): void
    {
        if (!$this->objectionChanged) {
            return;
        }

        $actor = auth()->user();
        $project = $this->record;

        $recipients = User::query()
            ->whereHas('roles', fn($q) => $q->where('name', 'super_admin'))
            ->where('id', '!=', $actor->id)
            ->get();

        Notification::make()
            ->title($project->objection ? 'Objection raised on a program' : 'Objection removed from a program')
            ->body($actor->name . ' updated the objection on "' . ($project->title ?: 'Program') . '".'
                . ($project->objection_reason ? ' Reason: ' . Str::limit($project->objection_reason, 150) : ''))
            ->icon('heroicon-o-exclamation-triangle')
            ->warning()
            ->actions([
                Action::make('view')
                    ->label('View program')
                    ->url(ProjectResource::getUrl('edit', ['record' => $project]))
                    ->markAsRead(),
            ])
            ->sendToDatabase($recipients);
    }

    protected function getFormActions(): array
    {
        return [

            $this->getCancelFormAction()
                ->label('Cancel')
                ->icon('heroicon-m-x-mark')
                ->outlined()
                ->extraAttributes(['class' => 'fi-ac-cancel']),

            Action::make('saveDraft')
                ->label('Save As Draft')
                ->icon('heroicon-o-bookmark')
                // Only an existing draft can be saved as a draft again. Previously any editor
                // (incl. Data Entry / Compliance, who may not change status) could push a
                // Completed / Ongoing project back to Draft and hide it from reports (BUG-006).
                ->visible(fn(): bool => $this->record->status === ProjectStatus::Draft)
                ->authorize(fn(): bool => $this->record->status === ProjectStatus::Draft
                    && auth()->user()->can('update', $this->record))
                ->action(function () {
                    $draftData = $this->prepareDraftData($this->editableDraftState());

                    $this->record->update($draftData);
                    $this->saveDraftRelationships();

                    $this->getSavedNotification()?->send();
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
                ->modalContent(view('crs.filament.modals.draft-confirmation'))
                ->extraAttributes(['class' => 'fi-ac-secondary']),

            $this->getSaveFormAction()
                ->label('Save Changes')
                ->extraAttributes(['class' => 'fi-ac-primary']),

        ];
    }

    protected function getActionBarFormActions(): array
    {
        return array_reverse($this->getFormActions());
    }
}
