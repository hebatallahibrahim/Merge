<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\TechnicalChange;
use App\Enums\PartnerPermission;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Deviations from the agreed specification.
 *
 * The contracted specification stays the reference. Where site
 * conditions, survey findings, drilling results or water testing differ
 * from what was expected, the change is written down with its technical
 * justification and waits for approval.
 */
class TechnicalChangesRelationManager extends RelationManager
{
    protected static string $relationship = 'technicalChanges';

    protected static ?string $title = 'Technical changes';

    /** A partner login sees this tab only if it is ticked on the login. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('viewTab', [$ownerRecord, PartnerPermission::ViewTechnicalChanges]) ?? false;
    }

    /**
     * Operations or Engineering may raise a change, since either can be the
     * one who finds the site differs from the plan.
     */
    private static function requests(): bool
    {
        $role = auth()->user()?->role;

        return $role !== null && ($role->managesProjects() || $role->approvesEngineering());
    }

    /** Deciding on a deviation from the contracted specification is an engineering sign-off. */
    private static function approves(): bool
    {
        return auth()->user()?->role?->approvesEngineering() ?? false;
    }

    /**
     * Filament makes a tab read-only on a view page, and the edit page is
     * for Operations alone, which left Finance, Engineering and the other
     * working roles with no way to add a row. Each action here carries its
     * own role check, so the tab is left open and those decide.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('engineering_stage_id')
                ->label('Stage')
                ->options(fn (): array => $this->getOwnerRecord()
                    ->engineeringStages()
                    ->get()
                    ->mapWithKeys(fn ($s) => [$s->id => $s->stage->label()])
                    ->all())
                ->searchable(),

            Textarea::make('original_specification')
                ->label('Agreed specification')
                ->required()->rows(3),

            Textarea::make('revised_specification')
                ->label('Proposed revision')
                ->required()->rows(3),

            Textarea::make('technical_justification')
                ->label('Technical justification')
                ->helperText('What was found on site that makes this necessary.')
                ->required()->rows(3),

            Toggle::make('is_major')
                ->label('Major change')
                ->helperText('Alters cost or scope materially.'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('engineeringStage.stage')
                    ->label('Stage')
                    ->formatStateUsing(fn (?EngineeringStage $state): string => $state?->label() ?? '—')
                    ->wrap(),

                TextColumn::make('original_specification')->label('Agreed')->limit(40)->wrap(),
                TextColumn::make('revised_specification')->label('Revised')->limit(40)->wrap(),

                IconColumn::make('is_major')->label('Major')->boolean(),

                TextColumn::make('status')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        TechnicalChange::APPROVED => 'success',
                        TechnicalChange::REJECTED => 'danger',
                        default => 'warning',
                    }),

                TextColumn::make('approvedBy.name')->label('Approved by')->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Request change')
                    ->visible(fn (): bool => self::requests() && ! $this->getOwnerRecord()->isArchived())
                    ->mutateDataUsing(function (array $data): array {
                        $data['status'] = TechnicalChange::PENDING;
                        $data['requested_by'] = Auth::id();
                        $data['requested_at'] = now();

                        return $data;
                    }),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (?TechnicalChange $r): bool => $r !== null && self::approves() && ! $this->getOwnerRecord()->isArchived() && $r->status === TechnicalChange::PENDING)
                    ->schema([Textarea::make('decision_note')->label('Note')->rows(2)])
                    ->action(function (TechnicalChange $record, array $data): void {
                        $record->forceFill([
                            'status' => TechnicalChange::APPROVED,
                            'approved_by' => Auth::id(),
                            'approved_at' => now(),
                            'decision_note' => $data['decision_note'] ?? null,
                        ])->save();

                        Notification::make()->success()->title('Change approved')->send();
                    }),

                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->visible(fn (?TechnicalChange $r): bool => $r !== null && self::approves() && ! $this->getOwnerRecord()->isArchived() && $r->status === TechnicalChange::PENDING)
                    ->schema([Textarea::make('decision_note')->label('Reason')->required()->rows(2)])
                    ->action(function (TechnicalChange $record, array $data): void {
                        $record->forceFill([
                            'status' => TechnicalChange::REJECTED,
                            'approved_by' => Auth::id(),
                            'approved_at' => now(),
                            'decision_note' => $data['decision_note'],
                        ])->save();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
