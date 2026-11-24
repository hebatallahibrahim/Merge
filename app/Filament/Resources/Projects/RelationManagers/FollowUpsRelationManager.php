<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Project\Actions\RecordFollowUp;
use App\Domain\Project\Models\ProjectFollowUp;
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
use Illuminate\Database\Eloquent\Model;

/**
 * Post-handover follow-up (the client's workbook, phase 07): the visits
 * booked when the well closed, and what each found. Open on archived
 * wells too, since this work starts after the record is closed.
 */
class FollowUpsRelationManager extends RelationManager
{
    protected static string $relationship = 'followUps';

    protected static ?string $title = 'Follow-up';

    /** Once a well is closed, for the charity's own staff. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $user !== null && ! $user->isPartner()
            && ($ownerRecord->status::getMorphClass() === 'closed' || $ownerRecord->followUps()->exists());
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    /** Operations runs the visits, with the partner in the field. */
    private static function canRecord(): bool
    {
        return auth()->user()?->role?->managesProjects() ?? false;
    }

    private static function fields(): array
    {
        return [
            Select::make('operational_status')->label('The well was found')->options(ProjectFollowUp::STATUSES)->required(),
            DatePicker::make('visited_on')->label('Visited on')->default(today()),
            TextInput::make('maintenance_contact')->label('Maintenance contact')->maxLength(255),
            DatePicker::make('warranty_until')->label('Warranty until'),
            Textarea::make('findings')->rows(2),
            Textarea::make('repair_action')
                ->label('Repair action')
                ->helperText('Needed when the well is not fully operational.')
                ->rows(2),
            TextInput::make('report_link')->label('Visit report (link)')->url()->maxLength(2048),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->description('Visits after handover, booked when the well closed. They feed the Operational Wells Rate.')
            ->emptyStateHeading('No visits booked')
            ->columns([
                TextColumn::make('due_date')
                    ->label('Due')
                    ->date('d M Y')
                    ->color(fn (ProjectFollowUp $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (ProjectFollowUp $record): ?string => $record->isOverdue() ? 'Overdue' : null),
                TextColumn::make('operational_status')
                    ->label('Found')
                    ->badge()
                    ->placeholder('Not yet visited')
                    ->formatStateUsing(fn (?string $state): string => ProjectFollowUp::STATUSES[$state] ?? '—')
                    ->color(fn (?string $state): string => match ($state) {
                        'operational' => 'success',
                        'partly_operational' => 'warning',
                        'not_operational' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('visited_on')->date('d M Y')->placeholder('—'),
                TextColumn::make('repair_action')->limit(50)->placeholder('—')->wrap(),
                TextColumn::make('maintenance_contact')->label('Maintenance')->placeholder('—')->toggleable(),
            ])
            ->headerActions([
                Action::make('book')
                    ->label('Book a visit')
                    ->icon('heroicon-m-plus')
                    ->visible(fn (): bool => self::canRecord())
                    ->schema([DatePicker::make('due_date')->label('Due on')->required()])
                    ->action(function (array $data): void {
                        $this->getOwnerRecord()->followUps()->create(['due_date' => $data['due_date']]);
                        Notification::make()->success()->title('Visit booked')->send();
                    }),
            ])
            ->recordActions([
                Action::make('record')
                    ->label(fn (ProjectFollowUp $record): string => $record->isDone() ? 'Edit' : 'Record visit')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->visible(fn (): bool => self::canRecord())
                    ->fillForm(fn (ProjectFollowUp $record): array => $record->only([
                        'operational_status', 'visited_on', 'maintenance_contact', 'warranty_until', 'findings', 'repair_action', 'report_link',
                    ]))
                    ->schema(self::fields())
                    ->action(function (ProjectFollowUp $record, array $data): void {
                        if (DomainStep::attempt(fn () => app(RecordFollowUp::class)->handle($record, $data))) {
                            Notification::make()->success()->title('Visit recorded')->send();
                        }
                    }),
            ])
            ->defaultSort('due_date');
    }
}
