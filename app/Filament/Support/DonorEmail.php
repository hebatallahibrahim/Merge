<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Donation\Actions\AskDonorCare;
use App\Domain\Donation\Actions\RecordDonorCommunication;
use App\Domain\Donation\Actions\SendDonorEmail;
use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Donation\Support\DonorEmailTemplates;
use App\Domain\Project\Models\Project;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Donor Care's two buttons on a donation (the client's Donor Care
 * workflow, 28 November 2026): Send Email, with its three templates, Send,
 * Save Draft and Cancel; and Add Communication Note. Both go through the
 * domain actions, which check the role and keep the history.
 */
final class DonorEmail
{
    /**
     * @param  Closure(): Donation  $donation
     * @param  bool  $fromDraft  Opened from a draft row of the history, to finish and send it.
     * @param  Closure(): void|null  $after
     */
    public static function sendAction(string $name, Closure $donation, bool $fromDraft = false, ?Closure $after = null): Action
    {
        return Action::make($name)
            ->label($fromDraft ? 'Continue' : 'Send Email')
            ->icon($fromDraft ? 'heroicon-o-pencil' : 'heroicon-o-envelope')
            ->visible(fn (): bool => SendDonorEmail::mayCommunicate(auth()->user()))
            ->modalHeading(fn (): string => 'Email to '.($donation()->donor_name ?: 'the donor'))
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Send')
            ->modalCancelActionLabel('Cancel')
            ->extraModalFooterActions(fn (Action $action): array => [
                $action->makeModalSubmitAction('saveDraft', arguments: ['draft' => true])
                    ->label('Save Draft')
                    ->color('gray'),
            ])
            ->fillForm(function (?Model $record) use ($donation, $fromDraft): array {
                $gift = $donation();
                $saved = $fromDraft && $record instanceof DonorCommunication ? $record : null;

                if ($saved !== null) {
                    $files = collect($saved->attachments ?? []);

                    return [
                        'project_id' => $saved->project_id,
                        'template' => $saved->template,
                        'to_email' => $saved->to_email ?? $gift->donor_email,
                        'subject' => $saved->subject,
                        'body' => $saved->body,
                        'document_ids' => $files->pluck('document_id')->filter()->values()->all(),
                    ];
                }

                $projects = $gift->projects()->pluck('id');

                return [
                    'to_email' => $gift->donor_email,
                    // A gift for one well is about that well.
                    'project_id' => $projects->count() === 1 ? $projects->first() : null,
                ];
            })
            ->schema(fn (): array => [
                TextInput::make('to_email')
                    ->label('To')
                    ->email()
                    ->required()
                    ->helperText('The donor\'s address from the donation. Change it here for this email only.'),

                Select::make('project_id')
                    ->label('Project')
                    ->options(fn (): array => $donation()->projects()->orderBy('project_id')->pluck('project_id', 'id')->all())
                    ->placeholder('About the donation as a whole')
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::applyTemplate($donation(), $get, $set)),

                Select::make('template')
                    ->label('Email template')
                    ->options(DonorEmailTemplates::options())
                    ->placeholder('No template: write your own')
                    ->helperText('Choosing a template replaces the subject and message below.')
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::applyTemplate($donation(), $get, $set)),

                TextInput::make('subject')->required()->maxLength(255),

                Textarea::make('body')->label('Message')->required()->rows(12),

                CheckboxList::make('document_ids')
                    ->label('Attach project documents')
                    ->helperText('Photos and documents filed on the project. A document kept as a link goes as its link.')
                    ->options(fn (Get $get): array => filled($get('project_id'))
                        ? ProjectDocument::where('project_id', $get('project_id'))->orderByDesc('created_at')->pluck('title', 'id')->all()
                        : [])
                    ->visible(fn (Get $get): bool => filled($get('project_id'))
                        && ProjectDocument::where('project_id', $get('project_id'))->exists())
                    ->columns(2),

                FileUpload::make('uploads')
                    ->label('Other attachments')
                    ->multiple()
                    // Private, like the project's documents.
                    ->disk('local')
                    ->directory('donor-communications')
                    ->storeFileNamesIn('upload_names')
                    ->acceptedFileTypes(EvidenceUploads::ACCEPTED_TYPES)
                    ->maxSize(EvidenceUploads::MAX_KILOBYTES),
            ])
            ->action(function (array $data, array $arguments, Action $action, ?Model $record) use ($donation, $fromDraft, $after): void {
                $draft = $fromDraft && $record instanceof DonorCommunication ? $record : null;
                $asDraft = (bool) ($arguments['draft'] ?? false);
                $sent = null;

                try {
                    DomainStep::attempt(function () use (&$sent, $donation, $draft, $data, $asDraft): void {
                        $sent = app(SendDonorEmail::class)->handle($donation(), auth()->user(), $data, $asDraft, $draft);
                    });
                } catch (TransportExceptionInterface $e) {
                    report($e);

                    Notification::make()->danger()
                        ->title('The email could not be sent')
                        ->body('Nothing was recorded. Check the site\'s mail settings, or save it as a draft and try again later.')
                        ->persistent()
                        ->send();
                    $action->halt();
                }

                if ($sent === null) {
                    $action->halt();
                }

                Notification::make()->success()
                    ->title($asDraft ? 'Draft saved' : 'Email sent')
                    ->body($asDraft ? 'It is in the communication history, to finish later.' : 'Sent to '.$sent->to_email.' and added to the communication history.')
                    ->send();

                if ($after) {
                    $after();
                }
            });
    }

    /**
     * @param  Closure(): Donation  $donation
     * @param  Closure(): void|null  $after
     */
    public static function noteAction(string $name, Closure $donation, ?Closure $after = null): Action
    {
        return Action::make($name)
            ->label('Add Communication Note')
            ->icon('heroicon-o-chat-bubble-left-ellipsis')
            ->color('gray')
            ->visible(fn (): bool => SendDonorEmail::mayCommunicate(auth()->user()))
            ->modalHeading('Add to the communication history')
            ->modalSubmitActionLabel('Save')
            ->schema(fn (): array => [
                Select::make('kind')
                    ->label('What happened')
                    ->options(DonorCommunication::MANUAL_KINDS)
                    ->default(DonorCommunication::KIND_NOTE)
                    ->required(),
                Select::make('project_id')
                    ->label('Project')
                    ->options(fn (): array => $donation()->projects()->orderBy('project_id')->pluck('project_id', 'id')->all())
                    ->placeholder('About the donation as a whole'),
                TextInput::make('subject')->maxLength(255),
                Textarea::make('body')->label('Note')->required()->rows(4),
                Select::make('communication_status')
                    ->label('Set communication status')
                    ->options(CommunicationStatus::options())
                    ->placeholder('Leave as it is'),
                DateTimePicker::make('occurred_at')->label('When')->default(now())->maxDate(now()->endOfDay())->required(),
            ])
            ->action(function (array $data, Action $action) use ($donation, $after): void {
                $done = DomainStep::attempt(fn () => app(RecordDonorCommunication::class)->handle(
                    $donation(),
                    auth()->user(),
                    $data['kind'],
                    $data['body'],
                    filled($data['project_id'] ?? null) ? (int) $data['project_id'] : null,
                    $data['subject'] ?? null,
                    filled($data['communication_status'] ?? null) ? CommunicationStatus::from($data['communication_status']) : null,
                    filled($data['occurred_at'] ?? null) ? Carbon::parse($data['occurred_at']) : null,
                ));

                if (! $done) {
                    $action->halt();
                }

                Notification::make()->success()->title('Added to the communication history')->send();

                if ($after) {
                    $after();
                }
            });
    }

    /**
     * Operations' side of the clarification step: asks Donor Care to get a
     * detail from the donor, which then shows as Follow-up Needed.
     *
     * @param  Closure(): Donation  $donation
     * @param  Closure(): void|null  $after
     */
    public static function askAction(string $name, Closure $donation, ?Closure $after = null): Action
    {
        return Action::make($name)
            ->label('Ask Donor Care')
            ->icon('heroicon-o-question-mark-circle')
            ->color('warning')
            ->visible(fn (): bool => AskDonorCare::mayAsk(auth()->user()))
            ->modalHeading('Ask Donor Care to contact the donor')
            ->modalDescription('Donor Care is notified, and the gift shows as Follow-up Needed until they record the answer.')
            ->modalSubmitActionLabel('Send to Donor Care')
            ->schema(fn (): array => [
                Select::make('project_id')
                    ->label('Project')
                    ->options(fn (): array => $donation()->projects()->orderBy('project_id')->pluck('project_id', 'id')->all())
                    ->placeholder('About the donation as a whole'),
                Textarea::make('question')
                    ->label('What do you need from the donor?')
                    ->required()
                    ->maxLength(2000)
                    ->rows(4),
            ])
            ->action(function (array $data, Action $action) use ($donation, $after): void {
                $done = DomainStep::attempt(fn () => app(AskDonorCare::class)->handle(
                    $donation(),
                    auth()->user(),
                    $data['question'],
                    filled($data['project_id'] ?? null) ? (int) $data['project_id'] : null,
                ));

                if (! $done) {
                    $action->halt();
                }

                Notification::make()->success()->title('Sent to Donor Care')->send();

                if ($after) {
                    $after();
                }
            });
    }

    /** Fills the subject and message from the chosen template, for the chosen well. */
    private static function applyTemplate(Donation $donation, Get $get, Set $set): void
    {
        $template = $get('template');

        if (blank($template)) {
            return;
        }

        $project = filled($get('project_id'))
            ? Project::with(['country', 'region', 'wellType'])->where('donation_id', $donation->getKey())->find($get('project_id'))
            : null;

        $set('subject', DonorEmailTemplates::subject($template, $donation, $project));
        $set('body', DonorEmailTemplates::body($template, $donation, $project));
    }
}
