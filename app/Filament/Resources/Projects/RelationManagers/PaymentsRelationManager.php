<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Domain\Payment\Actions\ApproveReconciliation;
use App\Domain\Payment\Actions\ReturnReconciliation;
use App\Domain\Payment\Actions\StartReconciliation;
use App\Domain\Payment\Actions\SubmitReconciliation;
use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Payment\Support\ProjectFinances;
use App\Domain\Payment\Support\ReconciliationStatus;
use App\Domain\Project\Actions\CorrectProjectFunding;
use App\Domain\Project\Actions\RecordProjectFunding;
use App\Domain\Project\Models\Project;
use App\Enums\PartnerPermission;
use App\Filament\Support\DomainStep;
use App\Filament\Support\FinancialDetails;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Callout;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Number;

/**
 * The well's money: funds received, payments to the partner, other
 * expenses, the approved budget and Finance's final reconciliation (the
 * client's workbook of 19 November 2026, "Funding confirmation control"
 * and "Final reconciliation").
 *
 * From the client's Finance review of 4 December 2026: money from donors
 * and money to the partner are recorded with separate buttons, which had
 * been mixed up in one "Record payment" form; a partner payment can be the
 * 70%, the 30%, the full amount or a custom amount; funds received are
 * adjusted as a Correction or a Refund with the trail kept; and the
 * reconciliation goes through stages to a second person's approval.
 *
 * Funds received go through RecordProjectFunding, so the funding status
 * follows them. They are never edited or deleted here: an adjustment is a
 * new row, with its type, reason, date and who made it.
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

    private function reconciliationStatus(): ReconciliationStatus
    {
        return $this->project()->reconciliationStatus();
    }

    /**
     * What is left to pay the partner under the contract, leaving out the
     * payment being edited. Null when the contract has no price.
     */
    private function unpaid(?ProjectPayment $editing = null): ?float
    {
        $price = $this->project()->contracted_amount;

        if ($price === null || (float) $price <= 0) {
            return null;
        }

        $paid = (float) $this->project()->payments()
            ->where('direction', ProjectPayment::DIRECTION_OUT)
            ->when($editing, fn (Builder $q) => $q->whereKeyNot($editing->getKey()))
            ->sum('amount');

        return max(0.0, round((float) $price - $paid, 2));
    }

    /** A set share of the contract (70%, 30% or 100%); null for a custom amount. */
    private function share(mixed $installment): ?float
    {
        $price = $this->project()->contracted_amount;

        if (! is_numeric($installment) || $price === null || (float) $price <= 0) {
            return null;
        }

        return round((float) $price * (int) $installment / 100, 2);
    }

    /** The figures in one line, for the charity's staff. */
    private function summary(): string
    {
        $f = ProjectFinances::of($this->project());
        $l = ProjectFinances::LABELS;
        $r = $this->project()->reconciliations()->with(['reconciledBy', 'approvedBy'])->first();
        $status = $this->reconciliationStatus();

        return collect([
            $l['budget'].' '.$this->money($f['budget']),
            $l['received'].' '.$this->money($f['received']),
            $f['refunded'] > 0 ? $l['refunded'].' '.$this->money($f['refunded']) : null,
            $f['gap'] !== null && $f['gap'] > 0 ? $l['gap'].' '.$this->money($f['gap']) : null,
            $l['committed'].' '.$this->money($f['committed']),
            $l['spent'].' '.$this->money($f['spent']),
            $f['variance'] !== null && $f['variance'] > 0 ? $l['variance'].' '.$this->money($f['variance']) : null,
            $l['balance'].' '.($f['balance'] >= 0 ? $this->money($f['balance']) : '−'.$this->money(abs($f['balance'])).' (Shortfall)'),
            $status === ReconciliationStatus::Reconciled && $r
                ? $status->label().' '.$r->approved_at?->format('d M Y').' (Approved By '.($r->approvedBy?->name ?? 'unknown').')'
                : $status->label(),
        ])->filter()->implode(' · ');
    }

    /** Money from donors: added to the funds held, which moves the funding status. */
    private function fundsSchema(): array
    {
        return [
            TextInput::make('amount')->label('Amount Received')->numeric()->prefix('$')->minValue(0.01)->required(),
            Textarea::make('note')->label('Note')->helperText('The donor or the gift reference, if it helps.')->rows(2),
        ];
    }

    /** Money to the partner: a set share of the contract, or a custom amount. */
    private function partnerSchema(?ProjectPayment $editing = null): array
    {
        return [
            Select::make('installment')
                ->label('Payment')
                ->options(ProjectPayment::INSTALLMENT_OPTIONS)
                ->required()
                ->live()
                ->afterStateUpdated(function (mixed $state, callable $set): void {
                    if (($share = $this->share($state)) !== null) {
                        $set('amount', $share);
                    }
                }),

            TextInput::make('amount')
                ->label('Amount Paid')
                ->numeric()->prefix('$')->minValue(0.01)->required()
                // A set share is that share of the contract price; nothing
                // goes beyond what is left to pay the partner. QA recorded
                // $10,000 as the 70% of a $4,500 contract. Anything beyond
                // the contract is an Other Expense.
                ->rule(fn (callable $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get, $editing): void {
                    $share = $this->share($get('installment'));

                    if ($share !== null && (float) $value > $share + 0.005) {
                        $fail(ProjectPayment::INSTALLMENT_OPTIONS[(int) $get('installment')].' of this contract is '.$this->money($share).'. Record anything beyond it as an expense.');

                        return;
                    }

                    $unpaid = $this->unpaid($editing);

                    if ($unpaid !== null && (float) $value > $unpaid + 0.005) {
                        $fail('Only '.$this->money($unpaid).' of the contract is left to pay the partner. Record anything beyond it as an expense.');
                    }
                })
                ->helperText(fn (): ?string => ($unpaid = $this->unpaid($editing)) !== null
                    ? 'Left to pay the partner: '.$this->money($unpaid).'.' : null),

            DatePicker::make('occurred_at')->label('Date Paid')->default(now())->required(),
            Textarea::make('note')->label('Note')->rows(2),
        ];
    }

    private function expenseSchema(): array
    {
        return [
            Select::make('expense_category')->label('Kind of Expense')->options(ProjectPayment::EXPENSE_CATEGORIES)->required(),
            TextInput::make('amount')->label('Amount')->numeric()->prefix('$')->minValue(0.01)->required(),
            DatePicker::make('occurred_at')->label('Date')->default(now())->required(),
            Textarea::make('note')->label('Note')->rows(2),
        ];
    }

    /** The figures and the notes, as each reconciliation step shows them. */
    private function reconciliationSchema(bool $notesEditable = true, bool $notesRequired = false): array
    {
        $figures = ProjectFinances::of($this->project());

        return [
            Callout::make('Financial Summary')->description($this->summary())
                ->status(ProjectFinances::needsExplanation($figures) ? 'warning' : 'success'),
            Textarea::make('notes')
                ->label('Reconciliation Notes')
                ->helperText('Needed when there is money left over or short, or spending is beyond the budget by more than '
                    .Number::percentage(config('wms.variance_threshold', 0.10) * 100).'.')
                ->default(fn (): ?string => $this->project()->reconciliations()->value('explanation'))
                ->disabled(! $notesEditable)
                ->required($notesRequired && ProjectFinances::needsExplanation($figures))
                ->rows(4),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            // A partner sees what it has been paid, not the gifts or costs behind it.
            ->modifyQueryUsing(fn (Builder $query) => auth()->user()?->isPartner()
                ? $query->where('direction', ProjectPayment::DIRECTION_OUT)
                : $query->with('recordedBy'))
            ->description(fn (): ?string => auth()->user()?->isPartner() ? null : $this->summary())
            ->columns([
                TextColumn::make('kind')
                    ->label('Type')
                    ->badge()
                    ->state(fn (ProjectPayment $record): string => $record->kindLabel())
                    ->color(fn (ProjectPayment $record): string => match (true) {
                        $record->direction === ProjectPayment::DIRECTION_OUT => 'warning',
                        $record->direction === ProjectPayment::DIRECTION_EXPENSE => 'gray',
                        $record->adjustment_type === ProjectPayment::ADJUSTMENT_REFUND => 'danger',
                        $record->adjustment_type === ProjectPayment::ADJUSTMENT_CORRECTION => 'info',
                        default => 'success',
                    })
                    ->description(fn (ProjectPayment $record): ?string => ProjectPayment::EXPENSE_CATEGORIES[$record->expense_category] ?? null),

                TextColumn::make('amount')->money('USD')->sortable(),

                TextColumn::make('installment_percentage')
                    ->label('Payment')
                    ->state(fn (ProjectPayment $record): ?string => $record->direction !== ProjectPayment::DIRECTION_OUT ? null : match ((int) $record->installment_percentage) {
                        70 => 'First (70%)',
                        30 => 'Final (30%)',
                        100 => 'Full Amount (100%)',
                        default => 'Custom Amount',
                    })
                    ->placeholder('—'),

                TextColumn::make('occurred_at')->label('Date')->date('d M Y')->sortable(),

                // The trail of who entered each row and when (client, 4 December
                // 2026). Finance's own record, not for the partner paid.
                TextColumn::make('recordedBy.name')->label('Recorded By')->placeholder('—')
                    ->visible(fn (): bool => ! (auth()->user()?->isPartner() ?? false)),
                TextColumn::make('created_at')->label('Recorded At')->dateTime('d M Y, H:i')->toggleable()
                    ->visible(fn (): bool => ! (auth()->user()?->isPartner() ?? false)),
                TextColumn::make('note')->limit(40)->placeholder('—')->toggleable()
                    ->tooltip(fn (ProjectPayment $record): ?string => $record->note)
                    ->visible(fn (): bool => ! (auth()->user()?->isPartner() ?? false)),
            ])
            ->headerActions([
                Action::make('recordFunds')
                    ->label('Record Funds Received')
                    ->icon('heroicon-m-arrow-down-tray')
                    ->modalHeading('Record Funds Received From Donors')
                    ->visible(fn (): bool => $this->isFinance())
                    ->schema(fn (): array => $this->fundsSchema())
                    ->action(function (array $data): void {
                        // Updates the funds held and the funding status with it.
                        if (DomainStep::attempt(fn () => app(RecordProjectFunding::class)->handle(
                            $this->project(), (float) $data['amount'], note: $data['note'] ?? null,
                        ))) {
                            $this->dispatch('project-updated');
                            Notification::make()->success()->title('Funds Received Recorded')->send();
                        }
                    }),

                Action::make('recordPartnerPayment')
                    ->label('Record Partner Payment')
                    ->icon('heroicon-m-arrow-up-tray')
                    ->color('gray')
                    ->modalHeading('Record Payment to the Partner')
                    ->visible(fn (): bool => $this->isFinance())
                    ->schema(fn (): array => $this->partnerSchema())
                    ->action(function (array $data): void {
                        $this->project()->payments()->create([
                            'direction' => ProjectPayment::DIRECTION_OUT,
                            'amount' => $data['amount'],
                            'installment_percentage' => is_numeric($data['installment']) ? (int) $data['installment'] : null,
                            'occurred_at' => $data['occurred_at'],
                            'note' => $data['note'] ?? null,
                            'currency' => $this->project()->currency,
                            'recorded_by' => Auth::id(),
                        ]);

                        Notification::make()->success()->title('Partner Payment Recorded')->send();
                    }),

                Action::make('recordExpense')
                    ->label('Record Expense')
                    ->icon('heroicon-m-receipt-percent')
                    ->color('gray')
                    ->visible(fn (): bool => $this->isFinance())
                    ->schema(fn (): array => $this->expenseSchema())
                    ->action(function (array $data): void {
                        $this->project()->payments()->create([
                            'direction' => ProjectPayment::DIRECTION_EXPENSE,
                            'amount' => $data['amount'],
                            'expense_category' => $data['expense_category'],
                            'occurred_at' => $data['occurred_at'],
                            'note' => $data['note'] ?? null,
                            'currency' => $this->project()->currency,
                            'recorded_by' => Auth::id(),
                        ]);

                        Notification::make()->success()->title('Expense Recorded')->send();
                    }),

                Action::make('adjustFunds')
                    ->label('Adjust Funds Received')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->visible(fn (): bool => $this->isFinance())
                    ->modalHeading('Adjust Funds Received (With Audit Trail)')
                    ->modalDescription('The first entry and every adjustment stay on record, each with its date and the name of who made it.')
                    ->schema([
                        Radio::make('adjustment_type')
                            ->label('Adjustment Type')
                            ->options(ProjectPayment::ADJUSTMENT_TYPES)
                            ->descriptions([
                                ProjectPayment::ADJUSTMENT_CORRECTION => 'Fixes a recording error. Enter a negative amount to take money off, positive to add.',
                                ProjectPayment::ADJUSTMENT_REFUND => 'Money returned to the donor, recorded as a refund of its own. Always taken off.',
                            ])
                            ->required()
                            ->live(),
                        TextInput::make('amount')
                            ->label('Adjustment Amount')
                            ->numeric()->prefix('$')->required()
                            ->minValue(fn (callable $get): ?float => $get('adjustment_type') === ProjectPayment::ADJUSTMENT_REFUND ? 0.01 : null),
                        Textarea::make('reason')->label('Adjustment Reason')->required()->rows(2),
                    ])
                    ->action(function (array $data): void {
                        if (DomainStep::attempt(fn () => app(CorrectProjectFunding::class)->handle(
                            $this->project(), auth()->user(), (float) $data['amount'], $data['reason'] ?? null, $data['adjustment_type'],
                        ))) {
                            $this->dispatch('project-updated');
                            Notification::make()->success()
                                ->title($data['adjustment_type'] === ProjectPayment::ADJUSTMENT_REFUND ? 'Refund recorded' : 'Correction recorded')
                                ->send();
                        }
                    }),

                FinancialDetails::action('budget', 'Approved Budget', fn (): Project => $this->project(), fn (): bool => $this->isFinance(), fn () => $this->dispatch('project-updated')),

                // The final reconciliation, one step at a time (client, 4 December 2026):
                // Pending Reconciliation → In Progress → Pending Approval → Reconciled and Closed.
                Action::make('startReconciliation')
                    ->label(fn (): string => $this->reconciliationStatus() === ReconciliationStatus::Reconciled ? 'Reconcile Again' : 'Start Reconciliation')
                    ->icon('heroicon-o-scale')
                    ->color('gray')
                    ->visible(fn (): bool => $this->isFinance() && ! $this->reconciliationStatus()->isOpen())
                    ->modalHeading('Final Financial Reconciliation')
                    ->modalDescription('Starts the reconciliation: Reconciliation In Progress. Submit it for approval when the figures are checked.')
                    ->modalSubmitActionLabel('Start Reconciliation')
                    ->schema(fn (): array => $this->reconciliationSchema())
                    ->action(function (array $data): void {
                        if (DomainStep::attempt(fn () => app(StartReconciliation::class)->handle(
                            $this->project(), auth()->user(), $data['notes'] ?? null,
                        ))) {
                            Notification::make()->success()->title('Reconciliation in Progress')->send();
                        }
                    }),

                Action::make('submitReconciliation')
                    ->label('Submit for Approval')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('gray')
                    ->visible(fn (): bool => $this->isFinance() && $this->reconciliationStatus() === ReconciliationStatus::InProgress)
                    ->modalHeading('Submit Reconciliation for Approval')
                    ->modalDescription('The figures are frozen as they stand now, with your name and the date. Someone else in Finance approves it.')
                    ->modalSubmitActionLabel('Submit for Approval')
                    ->schema(fn (): array => $this->reconciliationSchema(notesRequired: true))
                    ->action(function (array $data): void {
                        if (DomainStep::attempt(fn () => app(SubmitReconciliation::class)->handle(
                            $this->project(), auth()->user(), $data['notes'] ?? null,
                        ))) {
                            Notification::make()->success()->title('Submitted for Approval')->send();
                        }
                    }),

                Action::make('approveReconciliation')
                    ->label('Approve Reconciliation')
                    ->icon('heroicon-o-check-badge')
                    ->visible(fn (): bool => $this->isFinance()
                        && $this->reconciliationStatus() === ReconciliationStatus::PendingApproval
                        && (int) $this->project()->reconciliations()->value('reconciled_by') !== (int) auth()->id())
                    ->modalHeading('Approve Reconciliation')
                    ->modalDescription(fn (): string => 'Prepared by '.($this->project()->reconciliations()->first()?->reconciledBy?->name ?? 'unknown')
                        .'. Approving it marks the well Reconciled and Closed.')
                    ->modalSubmitActionLabel('Approve')
                    ->schema(fn (): array => $this->reconciliationSchema(notesEditable: false))
                    ->action(function (): void {
                        if (DomainStep::attempt(fn () => app(ApproveReconciliation::class)->handle($this->project(), auth()->user()))) {
                            Notification::make()->success()->title('Reconciled and Closed')->send();
                        }
                    }),

                Action::make('returnReconciliation')
                    ->label('Return for Changes')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->visible(fn (): bool => $this->isFinance()
                        && $this->reconciliationStatus() === ReconciliationStatus::PendingApproval
                        && (int) $this->project()->reconciliations()->value('reconciled_by') !== (int) auth()->id())
                    ->modalHeading('Return Reconciliation for Changes')
                    ->schema([
                        Textarea::make('reason')->label('What Needs Changing')->required()->rows(3),
                    ])
                    ->action(function (array $data): void {
                        if (DomainStep::attempt(fn () => app(ReturnReconciliation::class)->handle(
                            $this->project(), auth()->user(), (string) ($data['reason'] ?? ''),
                        ))) {
                            Notification::make()->success()->title('Returned to In Progress')->send();
                        }
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (ProjectPayment $record): bool => $this->isFinance() && $record->direction !== ProjectPayment::DIRECTION_IN)
                    ->schema(fn (ProjectPayment $record): array => $record->direction === ProjectPayment::DIRECTION_OUT
                        ? $this->partnerSchema($record)
                        : $this->expenseSchema())
                    ->mutateRecordDataUsing(function (array $data, ProjectPayment $record): array {
                        if ($record->direction === ProjectPayment::DIRECTION_OUT) {
                            $data['installment'] = $record->installment_percentage ?? ProjectPayment::INSTALLMENT_CUSTOM;
                        }

                        return $data;
                    })
                    ->mutateDataUsing(function (array $data, ProjectPayment $record): array {
                        if ($record->direction === ProjectPayment::DIRECTION_OUT) {
                            $data['installment_percentage'] = is_numeric($data['installment'] ?? null) ? (int) $data['installment'] : null;
                            unset($data['installment']);
                        }

                        return $data;
                    }),
                DeleteAction::make()
                    ->visible(fn (ProjectPayment $record): bool => $this->isFinance() && $record->direction !== ProjectPayment::DIRECTION_IN),
            ])
            ->defaultSort('occurred_at', 'desc');
    }
}
