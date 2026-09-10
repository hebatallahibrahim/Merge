<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Engineering\Actions\ApproveEngineeringStage;
use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The engineering checklist for one project.
 *
 * All sixteen stages exist for every project. Ones that do not apply are
 * marked as such rather than removed, so the decision stays on the
 * record instead of the stage quietly disappearing.
 */
class EngineeringStagesRelationManager extends RelationManager
{
    protected static string $relationship = 'engineeringStages';

    protected static ?string $title = 'Engineering';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sequence')->label('#')->sortable(),

                TextColumn::make('stage')
                    ->label('Stage')
                    ->formatStateUsing(fn (?EngineeringStage $state): string => $state?->label() ?? '—')
                    ->wrap(),

                TextColumn::make('requirement')
                    ->label('Applies')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'required' => 'Required',
                        'optional' => 'Optional',
                        default => 'N/A',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'required' => 'danger',
                        'optional' => 'gray',
                        default => 'gray',
                    }),

                IconColumn::make('is_approval_gate')
                    ->label('Gate')
                    ->boolean()
                    ->tooltip('Held by the system until signed off'),

                IconColumn::make('is_recorded_outcome')
                    ->label('External')
                    ->boolean()
                    ->tooltip('Decided outside the system. Recorded here only.'),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state ? str($state)->headline()->toString() : '—')
                    ->color(fn (?string $state): string => match ($state) {
                        ProjectEngineeringStage::APPROVED => 'success',
                        ProjectEngineeringStage::REJECTED => 'danger',
                        ProjectEngineeringStage::SUBMITTED => 'info',
                        ProjectEngineeringStage::IN_PROGRESS => 'warning',
                        ProjectEngineeringStage::NOT_APPLICABLE => 'gray',
                        default => 'gray',
                    }),

                TextColumn::make('approvedBy.name')->label('Approved by')->placeholder('—'),
                TextColumn::make('approved_at')->label('On')->date('d M Y')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('start')
                    ->label('Start')
                    ->icon('heroicon-o-play')
                    ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && $r->status === ProjectEngineeringStage::PENDING)
                    ->action(function (ProjectEngineeringStage $record): void {
                        $record->forceFill([
                            'status' => ProjectEngineeringStage::IN_PROGRESS,
                            'started_at' => now(),
                        ])->save();
                    }),

                // Stages the system holds until signed off.
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && ! $r->isSettled()
                        && ! $r?->is_recorded_outcome)
                    ->schema([Textarea::make('note')->rows(2)])
                    ->action(function (ProjectEngineeringStage $record, array $data): void {
                        // Throws if required deliverables are outstanding.
                        app(ApproveEngineeringStage::class)->handle($record, $data['note'] ?? null);

                        Notification::make()->success()->title('Stage approved')->send();
                    }),

                // Stages decided in the field. Nothing is checked; the
                // date and who was involved are what matter.
                Action::make('recordDone')
                    ->label('Mark as done')
                    ->icon('heroicon-o-pencil-square')
                    ->color('success')
                    ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && ! $r->isSettled()
                        && (bool) $r?->is_recorded_outcome)
                    ->schema([
                        DatePicker::make('completed_at')->label('Date')->default(now())->required(),
                        Textarea::make('note')
                            ->label('Who signed off, and any detail')
                            ->rows(2),
                    ])
                    ->action(function (ProjectEngineeringStage $record, array $data): void {
                        $record->forceFill([
                            'status' => ProjectEngineeringStage::APPROVED,
                            'completed_at' => $data['completed_at'],
                            'approved_by' => auth()->id(),
                            'approved_at' => now(),
                            'note' => $data['note'] ?? null,
                        ])->save();

                        Notification::make()->success()->title('Recorded')->send();
                    }),

                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && ! $r->isSettled())
                    ->schema([
                        Textarea::make('rejection_reason')->label('Reason')->required()->rows(3),
                    ])
                    ->action(function (ProjectEngineeringStage $record, array $data): void {
                        $record->forceFill([
                            'status' => ProjectEngineeringStage::REJECTED,
                            'rejection_reason' => $data['rejection_reason'],
                        ])->save();

                        Notification::make()->warning()->title('Stage rejected')->send();
                    }),

                Action::make('notApplicable')
                    ->label('Not applicable')
                    ->icon('heroicon-o-minus-circle')
                    ->color('gray')
                    ->visible(fn (?ProjectEngineeringStage $r): bool => $r !== null && ! $r->isSettled())
                    ->schema([
                        Textarea::make('note')
                            ->label('Why does this stage not apply?')
                            ->required()->rows(2),
                    ])
                    ->action(function (ProjectEngineeringStage $record, array $data): void {
                        $record->forceFill([
                            'status' => ProjectEngineeringStage::NOT_APPLICABLE,
                            'note' => $data['note'],
                            'completed_at' => now(),
                        ])->save();
                    }),
            ])
            ->defaultSort('sequence')
            ->paginated(false);
    }
}
