<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Payment\Actions\ApproveProjectBudget;
use App\Domain\Project\Models\Project;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * The project's financial details: approved budget, admin fee and the
 * donor's restriction. Finance sets them from the project page itself as
 * well as from the Payments tab (the client's Finance workflow, 28 November
 * 2026: "Project Details: view + limited edit, financial information only").
 *
 * From the client's Finance review of 4 December 2026: the admin fee is
 * entered as a rate or as an amount; the approval date is entered and
 * Approved By is recorded on its own; and the approved budget is never
 * taken from the gift less the fee. The screen shows both figures and the
 * difference between them, so the relationship is plain.
 */
final class FinancialDetails
{
    /**
     * @param  Closure(): Project  $project
     * @param  Closure(): bool  $visible
     */
    public static function action(string $name, string $label, Closure $project, Closure $visible, ?Closure $after = null): Action
    {
        $money = fn (?float $amount): string => $amount === null ? '—' : (string) Number::currency($amount, $project()->currency ?? 'USD');
        $gift = fn (): ?float => $project()->donation?->amountPerProject();

        // The fee as it stands in the form: typed as an amount, or worked
        // out from the rate and the gift.
        $fee = function (callable $get) use ($gift): ?float {
            if ($get('admin_fee_basis') === 'rate') {
                return filled($get('admin_fee_rate')) && $gift() !== null
                    ? round($gift() * (float) $get('admin_fee_rate') / 100, 2)
                    : null;
            }

            return filled($get('admin_fee')) ? (float) $get('admin_fee') : null;
        };

        $net = fn (callable $get): ?float => $gift() !== null ? round($gift() - ($fee($get) ?? 0), 2) : null;

        return Action::make($name)
            ->label($label)
            ->icon('heroicon-o-banknotes')
            ->color('gray')
            ->visible($visible)
            ->modalHeading('Approved Budget')
            ->modalDescription('Approved By is recorded as you when you save.')
            ->fillForm(fn (): array => [
                'approved_budget' => $project()->approved_budget ?? $project()->contracted_amount,
                'admin_fee_basis' => $project()->admin_fee_rate !== null ? 'rate' : 'amount',
                'admin_fee_rate' => $project()->admin_fee_rate,
                'admin_fee' => $project()->admin_fee,
                'budget_approved_on' => $project()->budget_approved_at?->toDateString() ?? today()->toDateString(),
                'donor_restriction' => $project()->donor_restriction,
            ])
            ->schema([
                TextEntry::make('gift')
                    ->label('Donation for This Well')
                    ->state(fn (): string => $gift() !== null ? $money($gift()) : 'No donation linked to this well'),

                Radio::make('admin_fee_basis')
                    ->label('Administrative Fee')
                    ->options([
                        'rate' => 'Administrative Fee Rate (%)',
                        'amount' => 'Administrative Fee Amount',
                    ])
                    ->inline()
                    ->default('amount')
                    ->live(),

                Grid::make(2)->schema([
                    TextInput::make('admin_fee_rate')
                        ->label('Administrative Fee Rate (%)')
                        ->numeric()->minValue(0)->maxValue(100)->suffix('%')
                        ->live(onBlur: true)
                        ->visible(fn (callable $get): bool => $get('admin_fee_basis') === 'rate')
                        ->helperText(fn (): ?string => $gift() === null ? 'With no donation linked, the rate cannot be turned into an amount.' : null),

                    TextEntry::make('admin_fee_worked_out')
                        ->label('Administrative Fee Amount')
                        ->state(fn (callable $get): string => $money($fee($get)))
                        ->visible(fn (callable $get): bool => $get('admin_fee_basis') === 'rate'),

                    TextInput::make('admin_fee')
                        ->label('Administrative Fee Amount')
                        ->numeric()->prefix('$')->minValue(0)
                        ->live(onBlur: true)
                        ->visible(fn (callable $get): bool => $get('admin_fee_basis') !== 'rate'),

                    TextEntry::make('net_donation')
                        ->label('Net Donation (After Administrative Fee)')
                        ->state(fn (callable $get): string => $money($net($get))),
                ]),

                TextInput::make('approved_budget')
                    ->label('Approved Project Budget')
                    ->helperText('Entered on its own. It is not worked out from the net donation.')
                    ->numeric()->prefix('$')->minValue(0.01)->required()
                    ->live(onBlur: true),

                TextEntry::make('difference')
                    ->label('Net Donation Against Approved Budget')
                    ->state(function (callable $get) use ($net, $money): string {
                        $netDonation = $net($get);

                        if ($netDonation === null || blank($get('approved_budget'))) {
                            return '—';
                        }

                        $difference = round($netDonation - (float) $get('approved_budget'), 2);

                        return match (true) {
                            abs($difference) < 0.01 => 'The same amount',
                            $difference > 0 => $money($difference).' more than the approved budget',
                            default => $money(abs($difference)).' less than the approved budget',
                        };
                    }),

                Grid::make(2)->schema([
                    DatePicker::make('budget_approved_on')
                        ->label('Budget Approval Date')
                        ->maxDate(today())
                        ->required(),

                    TextEntry::make('approved_by')
                        ->label('Approved By')
                        ->state(fn (): string => (auth()->user()?->name ?? '—').' (recorded automatically)'),
                ]),

                Textarea::make('donor_restriction')
                    ->label('Donor Restriction')
                    ->helperText('Anything the donor limited the gift to.')
                    ->rows(2),
            ])
            ->action(function (array $data) use ($project, $after): void {
                $byRate = ($data['admin_fee_basis'] ?? 'amount') === 'rate';

                if (DomainStep::attempt(fn () => app(ApproveProjectBudget::class)->handle(
                    $project(),
                    auth()->user(),
                    (float) $data['approved_budget'],
                    ! $byRate && filled($data['admin_fee'] ?? null) ? (float) $data['admin_fee'] : null,
                    $data['donor_restriction'] ?? null,
                    $byRate && filled($data['admin_fee_rate'] ?? null) ? (float) $data['admin_fee_rate'] : null,
                    filled($data['budget_approved_on'] ?? null) ? Carbon::parse($data['budget_approved_on']) : null,
                ))) {
                    Notification::make()->success()->title('Approved Budget Saved')->send();

                    if ($after) {
                        $after();
                    }
                }
            });
    }
}
