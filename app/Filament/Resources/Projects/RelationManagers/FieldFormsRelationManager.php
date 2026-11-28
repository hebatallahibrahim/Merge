<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Engineering\Actions\CheckFieldForm;
use App\Domain\Engineering\Actions\ReviseFieldForm;
use App\Domain\Engineering\Actions\SaveFieldForm;
use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Support\FieldFormCatalogue;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use App\Filament\Support\DomainStep;
use App\Filament\Support\FieldFormSchema;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The client's engineering field forms (E01 to E18), filled in on screen
 * and saved against the well (client decision, 23 November 2026).
 *
 * A form is saved as a draft, handed in, then checked or sent back by a
 * second person, as the sheet's two signatures ask. One well holds many
 * records of the same form: a drilling shift each, a sample each.
 */
class FieldFormsRelationManager extends RelationManager
{
    protected static string $relationship = 'fieldFormRecords';

    protected static ?string $title = 'Field forms';

    /** Whoever sees the well sees its forms; a partner fills them in. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('view', $ownerRecord) ?? false;
    }

    /**
     * Left open on the view page, as the other tabs are: each action
     * carries its own check.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    private function project(): Project
    {
        return $this->getOwnerRecord();
    }

    /** A finished well's records stay as they were signed. */
    private function isOpen(): bool
    {
        return ! $this->project()->status instanceof Closed
            && ! $this->project()->status instanceof Cancelled
            && ! $this->project()->isArchived();
    }

    /**
     * Filling a form in is handing in evidence: the charity's working
     * roles, and the partner building the well where its login allows.
     */
    private function canFill(): bool
    {
        return $this->isOpen() && (auth()->user()?->can('submitEvidence', $this->project()) ?? false);
    }

    /** Reopening a signed record is for the charity, not the partner whose work was signed. */
    private function canRevise(FieldFormRecord $record): bool
    {
        if (! $this->isOpen() || $record->isEditable()) {
            return false;
        }

        $role = auth()->user()?->role;

        // A partner may pull back only what it handed in itself, before the
        // check; anything signed, or recorded by the charity, is the
        // charity's to reopen.
        if (auth()->user()?->isPartner()) {
            return $record->status === FieldFormRecord::SUBMITTED && (int) $record->recorded_by === (int) auth()->id() && $this->canFill();
        }

        return $role !== null && ($role->approvesEngineering() || $role->managesProjects());
    }

    private function canSign(FieldFormRecord $record): bool
    {
        return $this->isOpen()
            && $record->status === FieldFormRecord::SUBMITTED
            && CheckFieldForm::maySign($record, auth()->user());
    }

    /**
     * Saves what the form window sent back. "Save and hand in" arrives as
     * the same submission with `submit` set.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $arguments
     */
    private function save(string $code, array $data, array $arguments, ?FieldFormRecord $record = null): void
    {
        $submit = (bool) ($arguments['submit'] ?? false);
        $saved = null;

        $done = DomainStep::attempt(function () use ($code, $data, $record, $submit, &$saved) {
            $saved = app(SaveFieldForm::class)->handle(
                project: $this->project(),
                code: $code,
                answers: $data,
                record: $record,
                submit: $submit,
                recordedByName: $data['recorded_by_name'] ?? null,
            );
        });

        if (! $done) {
            return;
        }

        $this->dispatch('project-updated');

        Notification::make()->success()
            ->title($submit ? "{$saved->reference()} handed in" : "{$saved->reference()} saved as a draft")
            ->body($submit ? 'It now waits for its check.' : null)
            ->send();
    }

    /** The form window, shared by a new record and one being corrected. */
    private function formWindow(Action $action, string $heading, ?string $description): Action
    {
        return $action
            ->modalHeading($heading)
            ->modalDescription($description)
            // Fits the screen: the form scrolls between a heading and
            // buttons that stay in view.
            ->modalWidth('7xl')
            ->stickyModalHeader()
            ->stickyModalFooter()
            ->modalSubmitActionLabel('Save draft')
            ->extraModalFooterActions(fn (Action $action): array => [
                $action->makeModalSubmitAction('handIn', arguments: ['submit' => true])
                    ->label('Save and hand in')
                    ->color('success'),
            ]);
    }

    /** @param array<string, mixed> $form */
    private function fillAction(array $form): Action
    {
        $code = $form['code'];

        return $this->formWindow(
            Action::make("fill_{$code}")->label(FieldFormCatalogue::name($form)),
            FieldFormCatalogue::name($form),
            $form['note'],
        )
            ->fillForm(fn (): array => FieldFormSchema::blank($form) + ['recorded_by_name' => auth()->user()?->name])
            ->schema(fn (): array => FieldFormSchema::components($form))
            ->action(fn (array $data, array $arguments) => $this->save($code, $data, $arguments));
    }

    /** "Recorded by … · Checked by …", and why a record was sent back. */
    private static function history(FieldFormRecord $record): string
    {
        return collect([
            $record->form()['note'] ?? null,
            'Recorded by '.($record->recorded_by_name ?: $record->recordedBy?->name ?: 'unknown')
                .($record->submitted_at ? ', handed in '.$record->submitted_at->format('d M Y') : ''),
            $record->status === FieldFormRecord::CHECKED
                ? 'Checked by '.($record->checkedBy?->name ?? 'unknown').' on '.$record->checked_at?->format('d M Y').'.'
                : null,
            $record->status === FieldFormRecord::RETURNED
                ? 'Returned by '.($record->checkedBy?->name ?? 'unknown').": {$record->check_note}"
                : null,
        ])->filter()->implode(' ');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['stage', 'recordedBy', 'checkedBy']))
            ->description('The engineering field forms E01 to E18 (Revision '.FieldFormCatalogue::REVISION.') and the project set-up forms P01 to P03, filled in on screen.')
            ->emptyStateHeading('No field forms yet')
            ->emptyStateDescription('Use "Fill in a form" to record the first one.')
            ->headerActions([
                // Grouped as the client's form index groups them.
                ActionGroup::make(collect(FieldFormCatalogue::all())
                    ->groupBy('group')
                    ->map(fn ($forms): ActionGroup => ActionGroup::make(
                        $forms->map(fn (array $form): Action => $this->fillAction($form))->all()
                    )->dropdown(false))
                    ->values()
                    ->all())
                    ->label('Fill in a form')
                    ->icon('heroicon-m-plus')
                    ->button()
                    // Eighteen long names: wide enough to read, and scrolling
                    // rather than running off a laptop screen.
                    ->dropdownWidth(Width::Large)
                    ->dropdownMaxHeight('60vh')
                    ->visible(fn (): bool => $this->canFill()),
            ])
            ->columns([
                TextColumn::make('record')
                    ->label('Record')
                    ->state(fn (FieldFormRecord $record): string => $record->reference())
                    ->description(fn (FieldFormRecord $record): string => "Revision {$record->revision}")
                    ->weight('medium'),

                TextColumn::make('form_code')
                    ->label('Form')
                    ->formatStateUsing(fn (FieldFormRecord $record): string => $record->form()['title'] ?? $record->form_code)
                    ->description(fn (FieldFormRecord $record): ?string => $record->stage?->stage?->label())
                    ->wrap(),

                TextColumn::make('asset')
                    ->label('Well / asset')
                    ->state(fn (FieldFormRecord $record): ?string => $record->data['asset_id'] ?? null)
                    ->placeholder('—'),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (FieldFormRecord $record): string => $record->statusLabel())
                    ->color(fn (?string $state): string => match ($state) {
                        FieldFormRecord::CHECKED => 'success',
                        FieldFormRecord::RETURNED => 'danger',
                        FieldFormRecord::SUBMITTED => 'info',
                        default => 'gray',
                    }),

                TextColumn::make('recorded')
                    ->label('Recorded by')
                    ->state(fn (FieldFormRecord $record): ?string => $record->recorded_by_name ?: $record->recordedBy?->name)
                    ->description(fn (FieldFormRecord $record): ?string => $record->submitted_at?->format('d M Y'))
                    ->placeholder('—'),

                TextColumn::make('checkedBy.name')
                    ->label('Checked by')
                    ->description(fn (FieldFormRecord $record): ?string => $record->checked_at?->format('d M Y'))
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('form_code')->label('Form')->options(FieldFormCatalogue::options()),
                SelectFilter::make('status')->options([
                    FieldFormRecord::DRAFT => 'Draft',
                    FieldFormRecord::SUBMITTED => 'Waiting for check',
                    FieldFormRecord::CHECKED => 'Checked',
                    FieldFormRecord::RETURNED => 'Returned',
                ]),
            ])
            ->recordActions([ActionGroup::make([
                Action::make('open')
                    ->label('Open')
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (FieldFormRecord $record): string => "{$record->reference()} · ".($record->form()['title'] ?? ''))
                    ->modalDescription(fn (FieldFormRecord $record): string => self::history($record))
                    ->modalWidth('7xl')
                    ->stickyModalHeader()
                    ->fillForm(fn (FieldFormRecord $record): array => FieldFormSchema::state($record))
                    ->schema(fn (FieldFormRecord $record): array => FieldFormSchema::components($record->form() ?? []))
                    ->disabledForm()
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Action::make('print')
                    ->label('Print')
                    ->icon('heroicon-o-printer')
                    ->url(fn (FieldFormRecord $record): string => route('field-forms.print', $record))
                    ->openUrlInNewTab(),

                $this->formWindow(
                    Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square'),
                    'Edit record',
                    null,
                )
                    ->modalHeading(fn (FieldFormRecord $record): string => "{$record->reference()} · ".($record->form()['title'] ?? ''))
                    ->modalDescription(fn (FieldFormRecord $record): string => self::history($record))
                    ->visible(fn (FieldFormRecord $record): bool => $this->canFill() && $record->isEditable())
                    ->fillForm(fn (FieldFormRecord $record): array => FieldFormSchema::state($record))
                    ->schema(fn (FieldFormRecord $record): array => FieldFormSchema::components($record->form() ?? []))
                    ->action(fn (FieldFormRecord $record, array $data, array $arguments) => $this->save($record->form_code, $data, $arguments, $record)),

                Action::make('handIn')
                    ->label('Hand in')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('info')
                    ->visible(fn (FieldFormRecord $record): bool => $this->canFill() && $record->isEditable())
                    ->requiresConfirmation()
                    ->modalDescription('The answers are fixed and the record waits for its check.')
                    ->action(fn (FieldFormRecord $record) => $this->save(
                        $record->form_code,
                        ($record->data ?? []) + ['recorded_by_name' => $record->recorded_by_name],
                        ['submit' => true],
                        $record,
                    )),

                Action::make('check')
                    ->label('Check and sign')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (FieldFormRecord $record): bool => $this->canSign($record))
                    ->modalDescription('Your name and today\'s date are recorded as the second signature.')
                    ->schema([Textarea::make('note')->rows(2)])
                    ->action(function (FieldFormRecord $record, array $data): void {
                        if (! DomainStep::attempt(fn () => app(CheckFieldForm::class)->handle($record, auth()->user(), true, $data['note'] ?? null))) {
                            return;
                        }

                        Notification::make()->success()->title("{$record->reference()} checked")->send();
                    }),

                Action::make('return')
                    ->label('Send back')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->visible(fn (FieldFormRecord $record): bool => $this->canSign($record))
                    ->schema([Textarea::make('note')->label('What has to be corrected?')->required()->rows(3)])
                    ->action(function (FieldFormRecord $record, array $data): void {
                        if (! DomainStep::attempt(fn () => app(CheckFieldForm::class)->handle($record, auth()->user(), false, $data['note'] ?? null))) {
                            return;
                        }

                        $this->dispatch('project-updated');

                        Notification::make()->warning()->title("{$record->reference()} sent back")->send();
                    }),

                Action::make('revise')
                    ->label('Reopen as a new revision')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn (FieldFormRecord $record): bool => $this->canRevise($record))
                    ->requiresConfirmation()
                    ->modalDescription('The record goes back to a draft with the next revision number, and its check is cleared.')
                    ->action(function (FieldFormRecord $record): void {
                        if (! DomainStep::attempt(fn () => app(ReviseFieldForm::class)->handle($record))) {
                            return;
                        }

                        $this->dispatch('project-updated');

                        Notification::make()->success()->title("{$record->reference()} reopened as revision {$record->revision}")->send();
                    }),
            ])
                ->label('Actions')
                ->icon('heroicon-m-ellipsis-vertical')
                ->button()
                ->size('sm')
                ->color('gray'),
            ])
            ->defaultSort('id', 'desc');
    }
}
