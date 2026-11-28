<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;

/**
 * The same notifications as the bell, kept on the dashboard so that what
 * happened since yesterday is the first thing anyone sees.
 */
class LatestNotifications extends TableWidget
{
    protected static ?string $heading = 'Notifications';

    protected static ?int $sort = 2;

    /**
     * Welcome page, top right, so they are in view as soon as someone signs
     * in (client, 28 Nov 2026). Partners see no figures beside them, so
     * theirs take the whole width.
     */
    public function getColumnSpan(): int|string|array
    {
        return auth()->user()?->isPartner() ? 'full' : ['default' => 'full', 'lg' => 7];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => DatabaseNotification::query()
                ->whereMorphedTo('notifiable', Auth::user())
                ->latest())
            ->columns([
                TextColumn::make('data.title')
                    ->label('What happened')
                    ->weight(fn (DatabaseNotification $record): string => $record->read_at === null ? 'bold' : 'normal')
                    ->description(fn (DatabaseNotification $record): ?string => $record->data['body'] ?? null)
                    ->wrap(),
                TextColumn::make('created_at')->label('When')->since()
                    ->tooltip(fn (DatabaseNotification $record): string => $record->created_at->format('d M Y H:i')),
            ])
            ->recordActions([
                Action::make('open')
                    ->label(fn (DatabaseNotification $record): string => $record->data['actions'][0]['label'] ?? 'Open')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->visible(fn (?DatabaseNotification $record): bool => isset($record?->data['actions'][0]['url']))
                    ->action(function (DatabaseNotification $record) {
                        $record->markAsRead();

                        return redirect($record->data['actions'][0]['url']);
                    }),
                Action::make('markRead')
                    ->label('Mark as read')
                    ->icon('heroicon-o-check')
                    ->color('gray')
                    ->visible(fn (?DatabaseNotification $record): bool => $record?->read_at === null)
                    ->action(fn (DatabaseNotification $record) => $record->markAsRead()),
            ])
            ->headerActions([
                Action::make('markAllRead')
                    ->label('Mark all as read')
                    ->color('gray')
                    ->visible(fn (): bool => Auth::user()?->unreadNotifications()->exists() ?? false)
                    ->action(fn () => Auth::user()->unreadNotifications->markAsRead()),
            ])
            ->emptyStateHeading('No notifications yet')
            ->emptyStateDescription('New gifts, stage changes, approvals needed and rejections appear here.')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5);
    }
}
