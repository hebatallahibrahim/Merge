<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Report\Actions\MarkReportSent;
use App\Domain\Report\Models\ProjectReport;
use App\Filament\Support\DomainStep;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The reports owed on a well (the client's workbook of 19 November
 * 2026): progress reports, the final project report and the donor impact
 * report, each with its due date. The final and donor reports are booked
 * when the well closes, and are made from the record, ready to print.
 *
 * Donor Care and Operations mark a report sent. Open on an archived well,
 * since the donor report can fall due after the record is archived.
 */
class ReportsRelationManager extends RelationManager
{
    protected static string $relationship = 'reports';

    protected static ?string $title = 'Reports';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $user !== null && ! $user->isPartner() && $user->can('view', $ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('type', array_keys(ProjectReport::TYPES))->with('sentBy'))
            ->emptyStateHeading('No reports booked')
            ->emptyStateDescription('The final and donor reports are booked when the well closes.')
            ->columns([
                TextColumn::make('type')->formatStateUsing(fn (ProjectReport $record): string => $record->typeLabel()),
                TextColumn::make('due_date')
                    ->label('Due')
                    ->date('d M Y')
                    ->placeholder('—')
                    ->color(fn (ProjectReport $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (ProjectReport $record): ?string => $record->isOverdue() ? 'Overdue' : null),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === ProjectReport::SENT ? 'Sent' : 'Due')
                    ->color(fn (?string $state): string => $state === ProjectReport::SENT ? 'success' : 'warning'),
                TextColumn::make('sent_at')
                    ->label('Sent')
                    ->date('d M Y')
                    ->placeholder('—')
                    ->description(fn (ProjectReport $record): ?string => $record->sent_to),
                TextColumn::make('sentBy.name')->label('By')->placeholder('—'),
            ])
            ->headerActions([
                Action::make('book')
                    ->label('Book a report')
                    ->icon('heroicon-m-plus')
                    ->visible(fn (): bool => MarkReportSent::maySend(auth()->user()))
                    ->schema([
                        Select::make('type')->options(ProjectReport::TYPES)->default(ProjectReport::PROGRESS)->required(),
                        DatePicker::make('due_date')->label('Due on')->required(),
                    ])
                    ->action(function (array $data): void {
                        $this->getOwnerRecord()->reports()->create([
                            'type' => $data['type'],
                            'due_date' => $data['due_date'],
                            'status' => ProjectReport::DUE,
                        ]);

                        Notification::make()->success()->title('Report booked')->send();
                    }),
            ])
            ->recordActions([
                Action::make('print')
                    ->label('Open report')
                    ->icon('heroicon-o-printer')
                    ->url(fn (ProjectReport $record): string => route('reports.print', [$this->getOwnerRecord(), $record]))
                    ->openUrlInNewTab(),

                Action::make('send')
                    ->label('Mark sent')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->visible(fn (ProjectReport $record): bool => ! $record->isSent() && MarkReportSent::maySend(auth()->user()))
                    ->schema([
                        TextInput::make('sent_to')->label('Sent to')->maxLength(255),
                        Textarea::make('note')->rows(2),
                    ])
                    ->action(function (ProjectReport $record, array $data): void {
                        if (DomainStep::attempt(fn () => app(MarkReportSent::class)->handle($record, auth()->user(), $data['sent_to'] ?? null, $data['note'] ?? null))) {
                            Notification::make()->success()->title('Marked sent')->send();
                        }
                    }),
            ])
            ->defaultSort('due_date');
    }
}
