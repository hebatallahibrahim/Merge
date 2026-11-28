<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\RelationManagers;

use App\Domain\Donation\Models\DonorCommunication;
use App\Domain\Donation\Support\DonorEmailTemplates;
use App\Filament\Resources\Donations\DonorCareActions;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * The donor's communication history, newest first: emails sent from the
 * system, emails the donor sent back, follow-up notes and updates (client
 * document, 28 November 2026). Entries are never edited or removed, so
 * the record of what the donor was told stays true.
 */
class CommunicationsRelationManager extends RelationManager
{
    protected static string $relationship = 'communications';

    protected static ?string $title = 'Communication history';

    // The tab's own buttons decide who may add; nothing here is edited.
    public function isReadOnly(): bool
    {
        return false;
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('kind')->label('What happened')
                ->formatStateUsing(fn (string $state): string => DonorCommunication::kinds()[$state] ?? $state),
            TextEntry::make('occurred_at')->label('When')->dateTime('d M Y H:i'),
            TextEntry::make('recipient')->label('To')->placeholder('—'),
            TextEntry::make('user.name')->label('By')->placeholder('—'),
            TextEntry::make('project.project_id')->label('About the well')->placeholder('The gift as a whole'),
            TextEntry::make('template')->label('Template')
                ->formatStateUsing(fn (?string $state): string => DonorEmailTemplates::options()[$state] ?? '—')
                ->placeholder('—'),
            TextEntry::make('subject')->placeholder('—')->columnSpanFull(),
            TextEntry::make('body')->label('Message')->columnSpanFull()
                ->formatStateUsing(fn (string $state): string => nl2br(e($state)))->html(),
            TextEntry::make('attachments')->label('Attachments')->columnSpanFull()
                ->formatStateUsing(fn ($state): string => basename((string) $state))
                ->listWithLineBreaks()
                ->placeholder('None'),
        ]);
    }

    public function table(Table $table): Table
    {
        $refresh = fn () => $this->dispatch('donation-updated');

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'project']))
            ->columns([
                TextColumn::make('occurred_at')->label('When')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('kind')->label('What happened')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => DonorCommunication::kinds()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        DonorCommunication::EMAIL_SENT, DonorCommunication::UPDATE_SENT => 'success',
                        DonorCommunication::EMAIL_RECEIVED => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('subject')->placeholder('—')->wrap()
                    ->description(fn (DonorCommunication $record): string => str($record->body)->squish()->limit(90)->toString()),
                TextColumn::make('project.project_id')->label('Well')->placeholder('—'),
                TextColumn::make('user.name')->label('By')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('kind')->label('What happened')->options(DonorCommunication::kinds()),
            ])
            ->headerActions([
                DonorCareActions::sendEmail(fn () => $this->getOwnerRecord(), $refresh),
                DonorCareActions::addNote(fn () => $this->getOwnerRecord(), $refresh),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('occurred_at', 'desc')
            ->emptyStateHeading('No communication yet')
            ->emptyStateDescription('Emails sent with "Send email" and notes added here appear in this history.');
    }
}
