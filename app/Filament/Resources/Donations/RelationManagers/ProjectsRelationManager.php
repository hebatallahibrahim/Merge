<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\RelationManagers;

use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\ProjectState;
use App\Domain\Project\Support\WorkStatus;
use App\Filament\Resources\Projects\ProjectResource;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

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

    // A tab on the donation page (the client's Donor Care design, Screen 02).
    protected static ?string $title = 'Project';

    protected static string|BackedEnum|null $icon = 'heroicon-o-square-3-stack-3d';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->projects()->count();
    }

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
                TextColumn::make('wellType.name')->label('Well Type')->placeholder('—'),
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
                    ->label('Funding Status')
                    ->badge()
                    ->formatStateUsing(fn (?PaymentStatus $state): string => $state?->label() ?? '—')
                    ->color(fn (?PaymentStatus $state): string => $state?->color() ?? 'gray'),
                TextColumn::make('amount_received')->label('Funds Received')->money('USD')->placeholder('—'),
                TextColumn::make('approved_budget')->label('Approved Budget')->money('USD')->placeholder('—'),
                TextColumn::make('admin_fee')->label('Administrative Fee')->money('USD')->placeholder('—'),
            ])
            ->recordUrl(fn (Project $record): string => ProjectResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                Action::make('viewProject')
                    ->label('View Project')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Project $record): string => ProjectResource::getUrl('view', ['record' => $record])),
            ])
            ->emptyStateHeading('No Wells Yet');
    }
}
