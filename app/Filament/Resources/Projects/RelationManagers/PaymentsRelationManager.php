<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Payment\Actions\ApproveProjectBudget;
use App\Domain\Payment\Actions\ReconcileProjectFinances;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Payment\Support\ProjectFinances;
use App\Domain\Project\Actions\CorrectProjectFunding;
use App\Domain\Project\Actions\RecordProjectFunding;
use App\Domain\Project\Models\Project;
use App\Enums\PartnerPermission;
use App\Filament\Support\DomainStep;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Number;

/**
 * The well's money: funds received, instalments to the partner, other
 * expenses, the approved budget and Finance's final reconciliation (the
 * client's workbook of 19 November 2026, "Funding confirmation control"
 * and "Final reconciliation").
 *
 * Funds received go through RecordProjectFunding, so the funding status
 * follows them. They are not edited or deleted here: a correction is a
 * new row with a note, which keeps the trail. Payments out and expenses
 * can be corrected by Finance.
 */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Payments';

    /** A partner login sees this tab only if it is ticked on the login. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('viewTab', [$ownerRecord, PartnerPermission::ViewPayments]) ?? false;
    }

    /** Each action carries its own role check, as on the other tabs. */
    public function isReadOnly(): bool
    {
        return false;
    }

    private function project(): Project
    {
        return $this->getOwnerRecord();
    }

    /** Money in and out is Finance's record to keep. */
    private function isFinance(): bool
    {
        return (auth()->user()?->role?->managesPayments() ?? false) && ! $this->project()->isArchived();
    }

    private function money(?float $amount): string
    {
        return $amount === null ? '—' : (string) Number::currency($amount, $this->project()->currency ?? 'USD');
    }

    /** The most an instalment to the partner can be, when the contract has a price. */
    private function installmentShare(?string $direction, mixed $percentage): ?float
    {
        $price = $this->project()->contracted_amount;

        if ($direction !== ProjectPayment::DIRECTION_OUT || blank($percentage) || $price === null || (float) $price <= 0) {
            return null;
        }

        return round((float) $price * (int) $percentage / 100, 2);
    }

    /** The figures in one line, for the charity's staff. */
    private function summary(): string
    {
        $f = ProjectFinances::of($this->project());

        return collect([
            'Budget '.$this->money($f['budget']),
            'received '.$this->money($f['received']),
            $f['gap'] !== null && $f['gap'] > 0 ? 'funding gap '.$this->money($f['gap']) : null,
            'committed '.$this->money($f['committed']),
            'spent '.$this->money($f['spent']),
            $f['variance'] !== null && $f['variance'] > 0 ? 'over budget by '.$this->money($f['variance']) : null,
            $f['balance'] >= 0 ? 'surplus '.$this->money($f['balance']) : 'shortfall '.$this->money(abs($f['balance'])),
            ($r = $this->project()->reconciliations()->with('reconciledBy')->first())
                ? 'reconciled '.$r->reconciled_at->format('d M Y').' by '.($r->reconciledBy?->name ?? 'unknown')
                : 'not reconciled',
        ])->filter()->implode(' · ');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('direction')
                ->options([
                    ProjectPayment::DIRECTION_IN => 'Funds received from donors',
                    ProjectPayment::DIRECTION_OUT => 'Installment paid to partner',
                    ProjectPayment::DIRECTION_EXPENSE => 'Other expense',
                ])
                ->required()
                ->live()
                // Funds received move the funding status, so they are not re-typed.
                ->disabledOn('edit'),

            // A negative "payment" would quietly cut the funds on record.
            TextInput::make('amount')->numeric()->prefix('$')->minValue(0.01)->required()
                // An instalment is its share of the contract price (70% or
                // 30%). QA recorded $10,000 as the 70% of a $4,500 contract;
                // anything beyond the contract is an "Other expense".
                ->rule(fn (callable $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    $share = $this->installmentShare($get('direction'), $get('installment_percentage'));

                    if ($share !== null && (float) $value > $share + 0.005) {
                        $fail('The '.$get('installment_percentage').'% instalment of this contract is '.$this->money($share).'. Record anything beyond it as an other expense.');
                    }
                }),

            Select::make('installment_percentage')
                ->label('Installment')
                ->options([70 => 'First (70%)', 30 => 'Final (30%)'])
                ->visible(fn (callable $get): bool => $get('direction') === ProjectPayment::DIRECTION_OUT),

            Select::make('expense_category')
                ->label('Kind of expense')
                ->options(ProjectPayment::EXPENSE_CATEGORIES)
                ->visible(fn (callable $get): bool => $get('direction') === ProjectPayment::DIRECTION_EXPENSE)
                ->required(fn (callable $get): bool => $get('direction') === ProjectPayment::DIRECTION_EXPENSE),

            DatePicker::make('occurred_at')->label('Date')->default(now())->required(),
            Textarea::make('note')->rows(2),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            // A partner sees what it has been paid, not the gifts or costs behind it.
            ->modifyQueryUsing(fn (Builder $query) => auth()->user()?->isPartner()
                ? $query->where('direction', ProjectPayment::DIRECTION_OUT)
                : $query)
            ->description(fn (): ?string => auth()->user()?->isPartner() ? null : $this->summary())
            ->columns([
                TextColumn::make('direction')
                    ->label('Direction')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        ProjectPayment::DIRECTION_IN => 'Received',
                        ProjectPayment::DIRECTION_EXPENSE => 'Expense',
                        default => 'Paid out',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        ProjectPayment::DIRECTION_IN => 'success',
                        ProjectPayment::DIRECTION_EXPENSE => 'gray',
                        default => 'warning',
                    })
                    ->description(fn (ProjectPayment $record): ?string => ProjectPayment::EXPENSE_CATEGORIES[$record->expense_category] ?? null),

                TextColumn::make('amount')->money('USD')->sortable(),

                TextColumn::make('installment_percentage')
                    ->label('Installment')
                    ->formatStateUsing(fn (?int $state): string => $state ? "{$state}%" : '—'),

                TextColumn::make('occurred_at')->label('Date')->date('d M Y')->sortable(),
                // Finance's own note on a payment is not for the partner paid.
                TextColumn::make('note')->limit(40)->placeholder('—')->toggleable()
                    ->visible(fn (): bool => ! (auth()->user()?->isPartner() ?? false)),
            ])
            ->headerActions([
                Action::make('record')
                    ->label('Record payment')
                    ->icon('heroicon-m-plus')
                    ->visible(fn (): bool => $this->isFinance())
                    ->schema(fn (Schema $schema): Schema => $this->form($schema))
                    ->action(function (array $data): void {
                        if (($data['direction'] ?? null) === ProjectPayment::DIRECTION_IN) {
                            // Updates the funds held and the funding status with it.
                            if (DomainStep::attempt(fn () => app(RecordProjectFunding::class)->handle(
                                $this->project(), (float) $data['amount'], note: $data['note'] ?? null,
                            ))) {
                                $this->dispatch('project-updated');
                                Notification::make()->success()->title('Funds recorded')->send();
                            }

                            return;
                        }

                        $this->project()->payments()->create([
                            'direction' => $data['direction'],
                            'amount' => $data['amount'],
                            'installment_percentage' => $data['installment_percentage'] ?? null,
                            'expense_category' => $data['expense_category'] ?? null,
                            'occurred_at' => $data['occurred_at'],
                            'note' => $data['note'] ?? null,
                            'currency' => $this->project()->currency,
                            'recorded_by' => Auth::id(),
                        ]);

                        Notification::make()->success()->title('Payment recorded')->send();
                    }),

                // A mistyped amount or a refund to the donor: its own row, with the reason.
                Action::make('correctFunds')
                    ->label('Correct funds received')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->visible(fn (): bool => $this->isFinance())
                    ->modalDescription('Enter a negative amount to take money off (a refund, or an amount typed too high), positive to add. The original row stays.')
                    ->schema([
                        TextInput::make('amount')->numeric()->prefix('$')->required(),
                        Textarea::make('reason')->required()->rows(2),
                    ])
                    ->action(function (array $data): void {
                        if (DomainStep::attempt(fn () => app(CorrectProjectFunding::class)->handle(
                            $this->project(), auth()->user(), (float) $data['amount'], $data['reason'] ?? null,
                        ))) {
                            $this->dispatch('project-updated');
                            Notification::make()->success()->title('Funds corrected')->send();
                        }
                    }),

                Action::make('budget')
                    ->label('Budget')
                    ->icon('heroicon-o-banknotes')
                    ->color('gray')
                    ->visible(fn (): bool => $this->isFinance())
                    ->modalHeading('Approved budget')
                    ->modalDescription('Signed by you as Finance, with today\'s date.')
                    ->fillForm(fn (): array => [
                        'approved_budget' => $this->project()->approved_budget ?? $this->project()->contracted_amount,
                        'admin_fee' => $this->project()->admin_fee,
                        'donor_restriction' => $this->project()->donor_restriction,
                    ])
                    ->schema([
                        TextInput::make('approved_budget')->label('Approved budget')->numeric()->prefix('$')->minValue(0.01)->required(),
                        TextInput::make('admin_fee')->label('Admin fee kept from the gift')->numeric()->prefix('$')->minValue(0),
                        Textarea::make('donor_restriction')
                            ->label('Donor restriction')
                            ->helperText('Anything the donor limited the gift to.')
                            ->rows(2),
                    ])
                    ->action(function (array $data): void {
                        if (DomainStep::attempt(fn () => app(ApproveProjectBudget::class)->handle(
                            $this->project(),
                            auth()->user(),
                            (float) $data['approved_budget'],
                            filled($data['admin_fee'] ?? null) ? (float) $data['admin_fee'] : null,
                            $data['donor_restriction'] ?? null,
                        ))) {
                            Notification::make()->success()->title('Budget approved')->send();
                        }
                    }),

                Action::make('reconcile')
                    ->label('Reconcile')
                    ->icon('heroicon-o-scale')
                    ->color('gray')
                    ->visible(fn (): bool => $this->isFinance())
                    ->modalHeading('Final financial reconciliation')
                    ->modalDescription('The figures are kept as they stand now, with your name and today\'s date.')
                    ->schema(fn (): array => [
                        Callout::make('The figures')->description($this->summary())
                            ->status(ProjectFinances::needsExplanation(ProjectFinances::of($this->project())) ? 'warning' : 'success'),
                        Textarea::make('explanation')
                            ->label('Explanation')
                            ->helperText('Needed when there is money left over or short, or spending is beyond the budget by more than '
                                .Number::percentage(config('wms.variance_threshold', 0.10) * 100).'.')
                            ->required(fn (): bool => ProjectFinances::needsExplanation(ProjectFinances::of($this->project())))
                            ->rows(3),
                    ])
                    ->action(function (array $data): void {
                        if (DomainStep::attempt(fn () => app(ReconcileProjectFinances::class)->handle(
                            $this->project(), auth()->user(), $data['explanation'] ?? null,
                        ))) {
                            Notification::make()->success()->title('Reconciled')->send();
                        }
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (ProjectPayment $record): bool => $this->isFinance() && $record->direction !== ProjectPayment::DIRECTION_IN),
                DeleteAction::make()
                    ->visible(fn (ProjectPayment $record): bool => $this->isFinance() && $record->direction !== ProjectPayment::DIRECTION_IN),
            ])
            ->defaultSort('occurred_at', 'desc');
    }
}
