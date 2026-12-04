<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Pages;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Donation\Actions\SendDonorEmail;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Donation\Support\DonorEmailBody;
use App\Domain\Donation\Support\DonorEmailTemplates;
use App\Domain\Project\Models\Project;
use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Support\DomainStep;
use App\Filament\Support\EvidenceUploads;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Attributes\Url;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Send Email to Donor as a page of its own (the client's Donor Care
 * design, 28 November 2026, Screen 03): the email on the left with a
 * formatting toolbar, the gift, the donor and the well on the right, and
 * Cancel, Save Draft and Send Email underneath. A draft from the history
 * opens here too, to be finished.
 *
 * Sending goes through SendDonorEmail, which checks the role, records the
 * email in the history and moves the communication status.
 */
class SendDonationEmail extends Page implements HasSchemas
{
    use InteractsWithRecord;
    use InteractsWithSchemas;

    protected static string $resource = DonationResource::class;

    protected string $view = 'filament.resources.donations.pages.send-donation-email';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** A draft from the history being finished. */
    #[Url]
    public ?int $draft = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(SendDonorEmail::mayCommunicate(auth()->user()), 403);

        $this->form->fill($this->initialState());
    }

    public function getTitle(): string
    {
        return 'Send Email to Donor';
    }

    public function getSubheading(): string
    {
        return 'Communicate with the donor regarding project updates, clarification, or completion.';
    }

    public function getBreadcrumbs(): array
    {
        return [
            DonationResource::getUrl('index') => 'Donations',
            DonationResource::getUrl('view', ['record' => $this->donation()]) => $this->donation()->reference,
            'Send Email',
        ];
    }

    public function donation(): Donation
    {
        /** @var Donation */
        return $this->getRecord();
    }

    /** The well the email is about, for the panel beside it. */
    public function selectedProject(): ?Project
    {
        $id = $this->data['project_id'] ?? null;

        return blank($id) ? null : $this->donation()->projects()->with(['country', 'region', 'wellType'])->find($id);
    }

    public function form(Schema $schema): Schema
    {
        $donation = $this->donation();

        return $schema
            ->statePath('data')
            ->components([
                Grid::make(2)->schema([
                    TextInput::make('to_email')
                        ->label('To')
                        ->email()
                        ->required()
                        ->prefixIcon('heroicon-o-envelope')
                        ->helperText('The donor\'s address from the donation. Change it here for this email only.'),

                    Select::make('template')
                        ->label('Email Template')
                        ->options(DonorEmailTemplates::options())
                        ->placeholder('No template: write your own')
                        ->helperText('Choosing a template replaces the subject and message below.')
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => $this->applyTemplate($get, $set)),
                ]),

                Select::make('project_id')
                    ->label('Project')
                    ->options(fn (): array => $donation->projects()->orderBy('project_id')->pluck('project_id', 'id')->all())
                    ->placeholder('About the donation as a whole')
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => $this->applyTemplate($get, $set)),

                TextInput::make('subject')->required()->maxLength(255),

                RichEditor::make('body')
                    ->label('Message')
                    ->required()
                    ->toolbarButtons([
                        ['bold', 'italic', 'underline', 'strike', 'link'],
                        ['h2', 'h3'],
                        ['bulletList', 'orderedList', 'blockquote'],
                        ['undo', 'redo'],
                    ])
                    ->extraInputAttributes(['style' => 'min-height: 16rem']),

                CheckboxList::make('document_ids')
                    ->label('Attach Project Documents')
                    ->helperText('Photos and documents filed on the project. A document kept as a link goes as its link.')
                    ->options(fn (Get $get): array => filled($get('project_id'))
                        ? ProjectDocument::where('project_id', $get('project_id'))->orderByDesc('created_at')->pluck('title', 'id')->all()
                        : [])
                    ->visible(fn (Get $get): bool => filled($get('project_id'))
                        && ProjectDocument::where('project_id', $get('project_id'))->exists())
                    ->columns(2),

                FileUpload::make('uploads')
                    ->label('Attachments')
                    ->multiple()
                    // Private, like the project's documents.
                    ->disk('local')
                    ->directory('donor-communications')
                    ->storeFileNamesIn('upload_names')
                    ->acceptedFileTypes(EvidenceUploads::ACCEPTED_TYPES)
                    ->rule(EvidenceUploads::extensionRule())
                    ->maxSize(EvidenceUploads::MAX_KILOBYTES),
            ]);
    }

    public function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('Cancel')
            ->color('gray')
            ->url(fn (): string => DonationResource::getUrl('view', ['record' => $this->donation()]));
    }

    public function saveDraftAction(): Action
    {
        return Action::make('saveDraft')
            ->label('Save Draft')
            ->icon('heroicon-o-document-arrow-down')
            ->color('gray')
            ->action(fn () => $this->submit(asDraft: true));
    }

    public function sendAction(): Action
    {
        return Action::make('send')
            ->label('Send Email')
            ->icon('heroicon-o-paper-airplane')
            ->action(fn () => $this->submit(asDraft: false));
    }

    private function submit(bool $asDraft): void
    {
        $data = $this->form->getState();
        $sent = null;

        try {
            DomainStep::attempt(function () use (&$sent, $data, $asDraft): void {
                $sent = app(SendDonorEmail::class)->handle($this->donation(), auth()->user(), $data, $asDraft, $this->savedDraft());
            });
        } catch (TransportExceptionInterface $e) {
            report($e);

            Notification::make()->danger()
                ->title('The Email Could Not Be Sent')
                ->body('Nothing was recorded. Check the site\'s mail settings, or save it as a draft and try again later.')
                ->persistent()
                ->send();

            return;
        }

        if ($sent === null) {
            return;
        }

        Notification::make()->success()
            ->title($asDraft ? 'Draft saved' : 'Email sent')
            ->body($asDraft ? 'It is in the communication history, to finish later.' : 'Sent to '.$sent->to_email.' and added to the communication history.')
            ->send();

        $this->redirect(DonationResource::getUrl('view', ['record' => $this->donation()]));
    }

    private function savedDraft(): ?DonorCommunication
    {
        if ($this->draft === null) {
            return null;
        }

        return $this->donation()->communications()
            ->where('status', DonorCommunication::STATUS_DRAFT)
            ->find($this->draft);
    }

    /** @return array<string, mixed> */
    private function initialState(): array
    {
        $gift = $this->donation();

        if (($saved = $this->savedDraft()) !== null) {
            return [
                'project_id' => $saved->project_id,
                'template' => $saved->template,
                'to_email' => $saved->to_email ?? $gift->donor_email,
                'subject' => $saved->subject,
                'body' => DonorEmailBody::toHtml($saved->body),
                'document_ids' => collect($saved->attachments ?? [])->pluck('document_id')->filter()->values()->all(),
            ];
        }

        $projects = $gift->projects()->pluck('id');

        return [
            'to_email' => $gift->donor_email,
            // A gift for one well is about that well.
            'project_id' => $projects->count() === 1 ? $projects->first() : null,
        ];
    }

    /** Fills the subject and message from the chosen template, for the chosen well. */
    private function applyTemplate(Get $get, Set $set): void
    {
        $template = $get('template');

        if (blank($template)) {
            return;
        }

        $project = filled($get('project_id'))
            ? Project::with(['country', 'region', 'wellType'])->where('donation_id', $this->donation()->getKey())->find($get('project_id'))
            : null;

        $set('subject', DonorEmailTemplates::subject($template, $this->donation(), $project));
        $set('body', DonorEmailBody::toHtml(DonorEmailTemplates::body($template, $this->donation(), $project)));
    }
}
