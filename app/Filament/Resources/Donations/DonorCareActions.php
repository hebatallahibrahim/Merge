<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations;

use App\Domain\Donation\Actions\RecordDonorCommunication;
use App\Domain\Donation\Actions\SendDonorEmail;
use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Donation\Support\DonorEmailTemplates;
use App\Domain\Project\Models\Project;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Throwable;

/**
 * Donor Care's quick actions on a gift (client document, 28 November
 * 2026): Send Email, Add Communication Note, and keeping the donor's
 * contact details current. Used on the gift's page and its
 * Communication tab.
 */
final class DonorCareActions
{
    /** @param  Closure(): Donation  $donation */
    public static function sendEmail(Closure $donation, ?Closure $after = null): Action
    {
        return Action::make('sendDonorEmail')
            ->label('Send email')
            ->icon('heroicon-o-envelope')
            ->color('primary')
            ->visible(fn (): bool => auth()->user()?->can('contactDonor', $donation()) ?? false)
            ->modalHeading('Email the donor')
            ->modalDescription('Choose a template, then read and edit the message before sending. The email is kept in the donor\'s communication history.')
            ->modalSubmitActionLabel('Send')
            ->modalWidth('3xl')
            ->fillForm(fn (): array => [
                'to' => $donation()->donor_email,
                'project_id' => $donation()->projects()->orderBy('id')->value('id'),
            ])
            ->schema([
                Select::make('project_id')
                    ->label('About the well')
                    ->options(fn (): array => self::wells($donation()))
                    ->placeholder('The gift as a whole')
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::fillDraft($donation(), $get, $set)),
                Select::make('template')
                    ->label('Email template')
                    ->options(DonorEmailTemplates::options())
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::fillDraft($donation(), $get, $set)),
                TextInput::make('to')
                    ->label('To')
                    ->email()
                    ->required()
                    ->helperText('The donor\'s email. Kept on the gift the first time it is used.'),
                TextInput::make('subject')->required()->maxLength(255),
                Textarea::make('body')->label('Message')->rows(12)->required(),
                FileUpload::make('attachments')
                    ->label('Attachments')
                    ->helperText('Photos of the finished well, or supporting documents.')
                    ->multiple()
                    ->disk('local')
                    ->directory('donor-emails')
                    ->visibility('private')
                    ->maxSize(10240)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf']),
            ])
            ->action(function (array $data) use ($donation, $after): void {
                try {
                    app(SendDonorEmail::class)->handle($donation(), auth()->user(), [
                        'to' => $data['to'],
                        'subject' => $data['subject'],
                        'body' => $data['body'],
                        'template' => $data['template'] ?? null,
                        'project_id' => $data['project_id'] ?? null,
                        'attachments' => array_values((array) ($data['attachments'] ?? [])),
                    ]);
                } catch (Throwable $e) {
                    report($e);
                    Notification::make()->danger()->title('The email was not sent')
                        ->body('Nothing was recorded. Check the address and try again, or tell an Administrator.')
                        ->send();

                    return;
                }

                Notification::make()->success()->title('Email sent to '.$data['to'])->send();
                $after?->__invoke();
            });
    }

    /** @param  Closure(): Donation  $donation */
    public static function addNote(Closure $donation, ?Closure $after = null): Action
    {
        $kinds = DonorCommunication::kinds();
        unset($kinds[DonorCommunication::EMAIL_SENT]);

        return Action::make('addDonorNote')
            ->label('Add note')
            ->icon('heroicon-o-chat-bubble-left-ellipsis')
            ->color('gray')
            ->visible(fn (): bool => auth()->user()?->can('contactDonor', $donation()) ?? false)
            ->modalHeading('Add to the communication history')
            ->fillForm(fn (): array => [
                'kind' => DonorCommunication::NOTE,
                'occurred_at' => now(),
                'communication_status' => $donation()->communication_status?->value,
            ])
            ->schema([
                Select::make('kind')->label('What happened')->options($kinds)->required(),
                Select::make('project_id')
                    ->label('About the well')
                    ->options(fn (): array => self::wells($donation()))
                    ->placeholder('The gift as a whole'),
                TextInput::make('subject')->maxLength(255),
                Textarea::make('body')->label('Note')->rows(5)->required(),
                DateTimePicker::make('occurred_at')->label('When')->required()->maxDate(now()),
                Select::make('communication_status')
                    ->label('Communication status')
                    ->options(CommunicationStatus::options())
                    ->placeholder('Not started'),
            ])
            ->action(function (array $data) use ($donation, $after): void {
                app(RecordDonorCommunication::class)->handle($donation(), auth()->user(), $data);

                Notification::make()->success()->title('Added to the history')->send();
                $after?->__invoke();
            });
    }

    /**
     * The donor's contact details, which Donor Care gathers (they come
     * from the CRM only once integrations are switched on).
     *
     * @param  Closure(): Donation  $donation
     */
    public static function editContact(Closure $donation, ?Closure $after = null): Action
    {
        return Action::make('editDonorContact')
            ->label('Donor contact')
            ->icon('heroicon-o-identification')
            ->color('gray')
            ->visible(fn (): bool => auth()->user()?->can('contactDonor', $donation()) ?? false)
            ->modalHeading('Donor contact details')
            ->fillForm(fn (): array => $donation()->only(['donor_email', 'donor_phone', 'donor_type', 'communication_status']))
            ->schema([
                TextInput::make('donor_email')->label('Email')->email()->maxLength(255),
                TextInput::make('donor_phone')->label('Phone')->tel()->maxLength(255),
                Select::make('donor_type')->label('Donor type')->options(self::donorTypes()),
                Select::make('communication_status')
                    ->label('Communication status')
                    ->options(CommunicationStatus::options())
                    ->placeholder('Not started'),
            ])
            ->action(function (array $data) use ($donation, $after): void {
                $donation()->update($data);

                Notification::make()->success()->title('Donor details saved')->send();
                $after?->__invoke();
            });
    }

    /** @return array<string, string> */
    public static function donorTypes(): array
    {
        return [
            'individual' => 'Individual',
            'family' => 'Family',
            'organisation' => 'Organisation',
            'mosque_or_community' => 'Mosque or community group',
        ];
    }

    /** @return array<int, string> the gift's wells */
    private static function wells(Donation $donation): array
    {
        return $donation->projects()->with('wellType')->orderBy('id')->get()
            ->mapWithKeys(fn (Project $p): array => [$p->getKey() => $p->project_id.($p->wellType ? ' · '.$p->wellType->name : '')])
            ->all();
    }

    private static function fillDraft(Donation $donation, Get $get, Set $set): void
    {
        if (blank($get('template'))) {
            return;
        }

        $project = filled($get('project_id')) ? $donation->projects()->find($get('project_id')) : null;
        $draft = DonorEmailTemplates::draft($get('template'), $donation, $project);

        $set('subject', $draft['subject']);
        $set('body', $draft['body']);
    }
}
