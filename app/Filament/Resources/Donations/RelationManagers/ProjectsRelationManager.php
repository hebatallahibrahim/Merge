<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\RelationManagers;

use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\ProjectState;
use App\Domain\Project\Support\WorkStatus;
use App\Filament\Resources\Projects\ProjectResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The wells a gift pays for, with what each has received and been
 * budgeted, so Finance can check the money received against the project
 * records (the client's Finance workflow, 28 November 2026), and Donor
 * Care sees which well to write about ("Related Projects"). Read only:
 * a gift is split into wells with "Create projects" on the list.
 */
class ProjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'projects';

    protected static ?string $title = 'Wells paid for by this gift';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('project_id')
            ->columns([
                TextColumn::make('project_id')->label('Project ID')->searchable(),
                TextColumn::make('wellType.name')->label('Well type')->placeholder('—'),
                TextColumn::make('status')
                    ->label('Stage')
                    ->badge()
                    ->formatStateUsing(fn (?ProjectState $state): string => $state?->label() ?? '—')
                    ->color(fn (?ProjectState $state): string => $state?->color() ?? 'gray'),
                TextColumn::make('work_status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Project $record): string => WorkStatus::of($record)->label())
                    ->color(fn (Project $record): string => WorkStatus::of($record)->color()),
                TextColumn::make('country.name')->label('Country')->placeholder('Not set'),
                TextColumn::make('payment_status')
                    ->label('Funding')
                    ->badge()
                    ->formatStateUsing(fn (?PaymentStatus $state): string => $state?->label() ?? '—')
                    ->color(fn (?PaymentStatus $state): string => $state?->color() ?? 'gray'),
                TextColumn::make('amount_received')->label('Funds received')->money('USD')->placeholder('—'),
                TextColumn::make('approved_budget')->label('Approved budget')->money('USD')->placeholder('—'),
                TextColumn::make('admin_fee')->label('Admin fee')->money('USD')->placeholder('—'),
            ])
            ->recordUrl(fn (Project $record): string => ProjectResource::getUrl('view', ['record' => $record]));
    }
}
