<?php

namespace App\Crs\Filament\Resources\ProjectResource\Pages\Concerns;

use App\Crs\Enums\ProjectStatus;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Shared "Save As Draft" logic for Create/Edit project pages (BUG-010).
 *
 * The old code saved $this->form->getRawState() straight to the model, which
 *  - included DISABLED (role-locked) fields, so a Compliance / Data Entry user
 *    could change locked values by editing Livewire state in the browser, and
 *  - never called saveRelationships(), so SDG goals, beneficiary types and all
 *    nationality / impact rows were silently lost.
 */
trait BuildsProjectDraft
{
    /**
     * Raw form state limited to fields the current user is allowed to edit.
     */
    protected function editableDraftState(): array
    {
        $raw = $this->form->getRawState();

        $editable = collect($this->form->getFlatFields())
            ->reject(fn ($field) => $field->isDisabled())
            ->keys()
            ->reject(fn ($key) => str_contains((string) $key, '.'))
            ->all();

        return Arr::only($raw, $editable);
    }

    protected function prepareDraftData(array $data): array
    {
        $current = $this->record ?? null;

        return array_merge($data, [
            'status' => ProjectStatus::Draft,
            'sub_phase' => null,
            'sub_code' => filled($data['sub_code'] ?? null) ? $data['sub_code']
                : ($current?->sub_code ?: 'DRAFT-' . Str::upper(Str::random(6))),
            'title' => filled($data['title'] ?? null) ? $data['title']
                : ($current?->title ?: 'Draft - ' . now()->format('Y-m-d H:i')),
            'donate_type' => ($data['donate_type'] ?? null) ?: ($current?->donate_type ?: 'Cash'),
        ]);
    }

    /**
     * Persist goals, beneficiary types and nationality rows for the draft.
     */
    protected function saveDraftRelationships(): void
    {
        $this->form->model($this->record)->saveRelationships();
    }
}
