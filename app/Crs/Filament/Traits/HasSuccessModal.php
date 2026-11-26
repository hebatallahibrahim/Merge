<?php

namespace App\Crs\Filament\Traits;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use Illuminate\View\View;

trait HasSuccessModal
{
    protected string $successModalId = 'record-created-modal';

    public ?string $createdRecordId = null;

    protected function getRedirectUrl(): string
    {
        return '';
    }

    protected function afterCreate(): void
    {
        $this->createdRecordId = $this->record?->getKey();

        $this->dispatch('open-modal', id: $this->getSuccessModalId());
    }

    public function redirectToRecord(): void
    {
        $resource = static::getResource();
        $recordId = $this->createdRecordId ?? $this->record?->getKey();

        // 1. Redirect if standalone View or Edit page routes exist
        if ($resource::hasPage('view') && $recordId) {
            $this->redirect($resource::getUrl('view', ['record' => $recordId]), navigate: true);
            return;
        }

        if ($resource::hasPage('edit') && $recordId) {
            $this->redirect($resource::getUrl('edit', ['record' => $recordId]), navigate: true);
            return;
        }

        // 2. Modals-only workflow: Close success modal
        $this->dispatch('close-modal', id: $this->getSuccessModalId());

        // 3. Programmatically mount the Edit modal on the table for this record
        if ($recordId && method_exists($this, 'mountTableAction')) {
            $this->mountTableAction('edit', $recordId);
        }
    }

    public function createAnotherOne(): void
    {
        $this->dispatch('close-modal', id: $this->getSuccessModalId());

        $resource = static::getResource();

        // 2. If a standalone Create page route exists, navigate there
        if ($resource::hasPage('create')) {
            $this->redirect($resource::getUrl('create'));
            return;
        }

        // 3. Modals-only workflow: Mount and open the 'create' header action modal
        if (method_exists($this, 'mountAction')) {
            $this->mountAction('create');
        }
    }

    public function getFooter(): ?View
    {
        return view('crs.filament.components.success-modal', [
            'modalId' => $this->getSuccessModalId(),
            'title' => $this->getSuccessModalTitle(),
            'subtitle' => $this->getSuccessModalSubtitle(),
        ]);
    }

    public function getSuccessModalId(): string
    {
        return $this->successModalId;
    }

    public function getSuccessModalTitle(): string|Htmlable
    {
        $modelLabel = Str::headline(static::getResource()::getModelLabel());

        return "{$modelLabel} Created Successfully";
    }

    public function getSuccessModalSubtitle(): string|Htmlable
    {
        return 'You can view it from the records list.';
    }
}