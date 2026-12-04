<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Tables;

use App\Domain\Donation\Models\CommunicationStatus;
use App\Domain\Donation\Models\Donation;
use App\Domain\Project\Actions\CreateProjectsFromDonation;
use App\Domain\Project\Support\WorkStatus;
use App\Domain\Report\Support\WellReport;
use App\Filament\Resources\Donations\Schemas\DonationInfolist;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Gifts, and the projects each one funded.
 *
 * The projects column is the useful one: a gift with a quantity of five
 * should show five projects, and a gift showing none has not been split
 * yet.
 */
class DonationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // The wells and their status facts in one go, for the Project Status column.
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['projects' => fn ($p) => $p->withWorkFacts(), 'sponsorshipItem']))
            ->columns([
                TextColumn::make('reference')->searchable()->sortable(),
                TextColumn::make('donor_name')->label('Donor')->placeholder('—')->searchable(),

                TextColumn::make('sponsorshipItem.external_name')
                    ->label('Item')->limit(35)->wrap()->placeholder('—')
                    // Donor Care searches by donor, reference or item.
                    ->searchable(),

                TextColumn::make('quantity')->label('Qty')->sortable(),

                TextColumn::make('amount')
                    ->money('USD')->sortable(),

                TextColumn::make('projects')
                    ->label('Projects')
                    ->state(fn (?Donation $record): int => $record?->projects()->count() ?? 0)
                    ->badge()
                    // Red means a gift still to be split; a general gift or a
                    // truck refill never will be, so its 0 is not a problem.
                    ->color(fn (?int $state, ?Donation $record): string => match (true) {
                        ! self::opensProjects($record) => 'gray',
                        ($state ?? 0) >= ($record?->quantity ?? 1) => 'success',
                        default => 'danger',
                    }),

                // A one-off gift is normal, so "no" is a grey dash, not a red cross.
                IconColumn::make('is_recurring')->label('Recurring')->boolean()
                    ->falseIcon('heroicon-o-minus')->falseColor('gray')
                    ->toggleable(),

                TextColumn::make('received_at')->date('d M Y')->sortable(),

                // Where the gift's wells stand (the client's Donor Care design,
                // Screen 01, "Project Status"), each status once.
                TextColumn::make('project_status')
                    ->label('Project Status')
                    ->badge()
                    ->state(fn (?Donation $record): array => $record === null ? [] : array_map(
                        fn (WorkStatus $s): string => $s->label(),
                        DonationInfolist::projectStatuses($record),
                    ))
                    ->color(fn (string $state): string => collect(WorkStatus::cases())
                        ->first(fn (WorkStatus $s): bool => $s->label() === $state)?->color() ?? 'gray')
                    ->placeholder('—'),

                // Where Donor Care's follow-up stands (the client's Donor Care workflow).
                // Nothing recorded yet reads "No Action", as on the client's screen.
                TextColumn::make('communication_status')
                    ->label('Communication')
                    ->badge()
                    ->state(fn (?Donation $record): string => $record?->communication_status?->value ?? 'none')
                    ->formatStateUsing(fn (string $state): string => CommunicationStatus::tryFrom($state)?->label() ?? 'No Action')
                    ->icon(fn (string $state): string => CommunicationStatus::tryFrom($state)?->icon() ?? 'heroicon-o-minus')
                    ->color(fn (string $state): string => CommunicationStatus::tryFrom($state)?->color() ?? 'gray'),

                TextColumn::make('donor_email')->label('Email')->placeholder('—')->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([

                // "Project Status" on the client's screen: the stage of the
                // wells the gift pays for, and their status as on the projects list.
                SelectFilter::make('project_stage')
                    ->label('Project Stage')
                    ->multiple()
                    ->options(fn (): array => WellReport::stages())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['values'] ?? null)
                        ? $query->whereHas('projects', fn (Builder $p) => $p->whereIn('status', $data['values']))
                        : $query),

                SelectFilter::make('project_status')
                    ->label('Project Status')
                    ->multiple()
                    ->options(fn (): array => collect(WorkStatus::cases())
                        ->mapWithKeys(fn (WorkStatus $s): array => [$s->value => $s->label()])->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['values'] ?? null)
                        ? $query->whereHas('projects', function (Builder $p) use ($data): void {
                            $p->where(function (Builder $q) use ($data): void {
                                foreach ($data['values'] as $value) {
                                    $q->orWhere(fn (Builder $one) => WorkStatus::constrain($one, WorkStatus::from($value)));
                                }
                            });
                        })
                        : $query),

                SelectFilter::make('communication_status')
                    ->label('Communication Status')
                    ->multiple()
                    ->options(['none' => 'No Action', ...CommunicationStatus::options()])
                    ->query(fn (Builder $query, array $data): Builder => blank($data['values'] ?? null)
                        ? $query
                        : $query->where(function (Builder $q) use ($data): void {
                            $q->whereIn('communication_status', array_diff($data['values'], ['none']));

                            if (in_array('none', $data['values'], true)) {
                                $q->orWhereNull('communication_status');
                            }
                        })),

                // Donor Care's own reminders (Set Follow-up on the donation).
                Filter::make('follow_up_due')
                    ->label('Follow-Up Due')
                    ->query(fn (Builder $query) => $query->whereNotNull('next_follow_up_on')->whereDate('next_follow_up_on', '<=', today())),

                Filter::make('not_split')
                    ->label('No Projects Created')
                    ->query(fn (Builder $query) => $query->doesntHave('projects')
                        ->whereDoesntHave('sponsorshipItem', fn (Builder $item) => $item->where('creates_project', false))),

                Filter::make('recurring')
                    ->label('Recurring Only')
                    ->query(fn (Builder $query) => $query->where('is_recurring', true)),
            ])
            ->recordActions([
                Action::make('createProjects')
                    ->label('Create Projects')
                    ->icon('heroicon-o-squares-plus')
                    ->requiresConfirmation()
                    ->modalDescription(fn (?Donation $record): string => 'This will create '.($record?->quantity ?? 1).' independent project(s), each with its own permanent identifier.')
                    // Opening projects is a project manager's call, not something
                    // every reader of the gift list may trigger.
                    ->visible(fn (?Donation $record): bool => $record !== null
                        && self::opensProjects($record)
                        && (auth()->user()?->role?->managesProjects() ?? false)
                        && $record->projects()->count() < $record->quantity)
                    ->action(function (Donation $record): void {
                        $created = app(CreateProjectsFromDonation::class)->handle($record);

                        Notification::make()
                            ->title($created->isEmpty() ? 'Nothing created' : $created->count().' project(s) created')
                            ->body($created->isEmpty()
                                ? 'This item does not create delivery projects.'
                                : $created->pluck('project_id')->implode(', '))
                            ->color($created->isEmpty() ? 'warning' : 'success')
                            ->send();
                    }),

                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            // Laid out above the list, as on the client's screen.
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['md' => 2, 'xl' => 4])
            ->defaultSort('received_at', 'desc');
    }

    /** False for what is only recorded: a general gift, a truck refill. */
    private static function opensProjects(?Donation $donation): bool
    {
        return $donation?->sponsorshipItem?->creates_project ?? true;
    }
}
