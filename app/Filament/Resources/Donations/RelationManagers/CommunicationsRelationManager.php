<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\RelationManagers;

use App\Domain\Donation\Actions\SendDonorEmail;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Donation\Support\DonorEmailBody;
use App\Domain\Donation\Support\DonorEmailTemplates;
use App\Filament\Support\DonorEmail;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/**
 * The donor's communication history (the client's Donor Care workflow,
 * 28 November 2026, Screen 02): emails sent and received, calls, notes
 * and updates, newest first. Entries are kept as they happened; only an
 * unsent draft can be finished or thrown away.
 */
class CommunicationsRelationManager extends RelationManager
{
    protected static string $relationship = 'communications';

    // A tab on the donation page (the client's design, Screen 02).
    protected static ?string $title = 'Communication';

    protected static string|BackedEnum|null $icon = 'heroicon-o-chat-bubble-left-right';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->communications()->count();
    }

    /** Each action checks the role itself. */
    public function isReadOnly(): bool
    {
        return false;
    }

    /** The page's Send Email and note buttons add rows here. */
    #[On('donor-communication-recorded')]
    public function refreshHistory(): void
    {
        $this->resetTable();
    }

    private function donation(): Donation
    {
        return $this->getOwnerRecord();
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('subject')
            ->modifyQueryUsing(fn ($query) => $query->with(['project', 'user']))
            ->columns([
                TextColumn::make('occurred_at')->label('Date')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('kind')
                    ->label('Type')
                    ->badge()
                    ->state(fn (DonorCommunication $record): string => $record->kindLabel())
                    ->color(fn (DonorCommunication $record): string => match (true) {
                        $record->isDraft(),
                        $record->kind === DonorCommunication::KIND_CLARIFICATION_REQUEST => 'warning',
                        $record->kind === DonorCommunication::KIND_EMAIL_SENT => 'success',
                        $record->kind === DonorCommunication::KIND_EMAIL_RECEIVED => 'info',
                        default => 'gray',
                    })
                    ->description(fn (DonorCommunication $record): ?string => DonorEmailTemplates::label($record->template)),
                TextColumn::make('subject')
                    ->placeholder('—')
                    ->wrap()
                    // Otherwise squeezed to a word a line by the columns beside it.
                    ->extraHeaderAttributes(['style' => 'min-width: 20rem'])
                    ->description(fn (DonorCommunication $record): string => str(DonorEmailBody::toText($record->body))->squish()->limit(90)->toString()),
                TextColumn::make('project.project_id')->label('Project')->placeholder('—'),
                TextColumn::make('to_email')->label('To')->placeholder('—')->toggleable(),
                TextColumn::make('user.name')->label('By')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('kind')
                    ->label('Type')
                    ->options([DonorCommunication::KIND_EMAIL_SENT => 'Email sent', ...DonorCommunication::MANUAL_KINDS]),
            ])
            ->recordActions([
                Action::make('read')
                    ->label('Open')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (DonorCommunication $record): string => $record->subject ?: $record->kindLabel())
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->schema(fn (DonorCommunication $record): array => [
                        TextEntry::make('meta')->hiddenLabel()->state($record->kindLabel().' · '.$record->occurred_at?->format('d M Y H:i')
                            .($record->user ? ' · '.$record->user->name : '')
                            .($record->to_email ? ' · to '.$record->to_email : '')),
                        // Cleaned, and plain-text messages keep their line breaks.
                        TextEntry::make('body')->label('Message')->state(DonorEmailBody::toHtml($record->body) ?: null)->html()->placeholder('—'),
                        TextEntry::make('attachments')->label('Attachments')
                            ->state(collect($record->attachments ?? [])->pluck('name')->filter()->implode(', '))
                            ->placeholder('None'),
                    ]),

                DonorEmail::sendAction('continueDraft', fn (): Donation => $this->donation(), fromDraft: true)
                    ->visible(fn (DonorCommunication $record): bool => $record->isDraft() && SendDonorEmail::mayCommunicate(auth()->user())),

                DeleteAction::make()
                    ->label('Discard draft')
                    ->visible(fn (DonorCommunication $record): bool => $record->isDraft() && SendDonorEmail::mayCommunicate(auth()->user())),
            ])
            ->emptyStateHeading('No communication yet')
            ->emptyStateDescription('Emails sent with Send Email, and notes added, appear here.');
    }
}
