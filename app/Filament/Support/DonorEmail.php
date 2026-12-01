<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Donation\Actions\AskDonorCare;
use App\Domain\Donation\Actions\RecordDonorCommunication;
use App\Domain\Donation\Actions\SendDonorEmail;
use App\Domain\Donation\Actions\SetDonorFollowUp;
use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Filament\Resources\Donations\DonationResource;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Donor Care's buttons on a donation (the client's Donor Care workflow,
 * 28 November 2026): Send Email, which opens its own page; Add
 * Communication Note; Set Follow-up; and Operations' Ask Donor Care. Each
 * goes through a domain action, which checks the role and keeps the
 * history.
 */
final class DonorEmail
{
    /**
     * Opens the Send Email page (the client's design, Screen 03), or a
     * draft from the history on it to be finished.
     *
     * @param  Closure(): Donation  $donation
     */
    public static function sendAction(string $name, Closure $donation, bool $fromDraft = false): Action
    {
        return Action::make($name)
            ->label($fromDraft ? 'Continue' : 'Send Email')
            ->icon($fromDraft ? 'heroicon-o-pencil' : 'heroicon-o-envelope')
            ->visible(fn (): bool => SendDonorEmail::mayCommunicate(auth()->user()))
            ->url(fn (?Model $record): string => DonationResource::getUrl('email', [
                'record' => $donation(),
                ...($fromDraft && $record instanceof DonorCommunication ? ['draft' => $record->getKey()] : []),
            ]));
    }

    /**
     * Sets when Donor Care will contact the donor again (Screen 02, "Set
     * Follow-up"). Clearing the date removes it.
     *
     * @param  Closure(): Donation  $donation
     * @param  Closure(): void|null  $after
     */
    public static function followUpAction(string $name, Closure $donation, ?Closure $after = null): Action
    {
        return Action::make($name)
            ->label('Set Follow-up')
            ->icon('heroicon-o-calendar-days')
            ->color('gray')
            ->visible(fn (): bool => SendDonorEmail::mayCommunicate(auth()->user()))
            ->modalHeading('Next follow-up with the donor')
            ->modalDescription('Donor Care is reminded on the day. Leave the date empty to clear it.')
            ->modalWidth('md')
            ->fillForm(fn (): array => [
                'next_follow_up_on' => $donation()->next_follow_up_on?->toDateString(),
                'next_follow_up_note' => $donation()->next_follow_up_note,
            ])
            ->schema([
                DatePicker::make('next_follow_up_on')->label('Date')->native(false)->minDate(today()),
                TextInput::make('next_follow_up_note')->label('About')->maxLength(255)
                    ->placeholder('e.g. Ask again about the dedication'),
            ])
            ->action(function (array $data) use ($donation, $after): void {
                $done = DomainStep::attempt(fn () => app(SetDonorFollowUp::class)->handle(
                    $donation(),
                    auth()->user(),
                    filled($data['next_follow_up_on'] ?? null) ? Carbon::parse($data['next_follow_up_on']) : null,
                    $data['next_follow_up_note'] ?? null,
                ));

                if ($done) {
                    Notification::make()->success()->title('Follow-up saved')->send();

                    if ($after) {
                        $after();
                    }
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
}
