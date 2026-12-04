<?php

declare(strict_types=1);

namespace App\Domain\Payment\Support;

use App\Domain\Payment\Models\ProjectPayment;
use App\Domain\Project\Models\Project;

/**
 * A well's money in one place, worked out from what is recorded (the
 * client's "Funding confirmation control"):
 *
 *   gift        the donor's gift as shared to this well
 *   admin fee   the charity's share kept from it
 *   budget      what the well may cost, approved by Finance
 *   received    money held for the well
 *   committed   the partner's contract
 *   paid        instalments paid to the partner
 *   expenses    other costs recorded against the well
 *   spent       paid + expenses
 *   gap         budget not yet covered by money received
 *   to pay      contract not yet paid out
 *   variance    spent against budget, as an amount and a share
 *   balance     received less spent: a surplus, or a shortfall if negative
 *
 *   net donation  the gift less the admin fee (not the budget: the two are
 *                 set apart, client, 4 December 2026)
 *   refunded      money returned to donors, already taken off received
 *
 * Everything is in the well's own currency. Mixing currencies across
 * wells is still a question for the client.
 */
final class ProjectFinances
{
    /**
     * The figures' names on screen and in exports, in the client's words
     * (Finance review, 4 December 2026).
     */
    public const LABELS = [
        'gift' => 'Donation',
        'admin_fee' => 'Administrative Fee',
        'net_donation' => 'Net Donation',
        'budget' => 'Approved Budget',
        'received' => 'Funds Received',
        'refunded' => 'Refunded to Donor',
        'gap' => 'Funding Gap',
        'committed' => 'Committed Amount',
        'paid' => 'Paid to Partner',
        'expenses' => 'Other Expenses',
        'spent' => 'Actual Expenditure',
        'to_pay' => 'Still to Pay Partner',
        'variance' => 'Over Budget By',
        'balance' => 'Available Balance',
    ];

    /**
     * @return array{gift: ?float, admin_fee: ?float, net_donation: ?float, budget: ?float, received: float,
     *               refunded: float, committed: ?float, paid: float, expenses: float, spent: float, gap: ?float,
     *               to_pay: ?float, variance: ?float, variance_share: ?float, balance: float, currency: string}
     */
    public static function of(Project $project): array
    {
        $sums = $project->payments()
            ->selectRaw('direction, sum(amount) as total')
            ->groupBy('direction')
            ->pluck('total', 'direction')
            ->map(fn ($v): float => round((float) $v, 2));

        $gift = $project->donation?->amountPerProject();
        $budget = $project->approved_budget !== null ? (float) $project->approved_budget : null;
        $committed = $project->contracted_amount !== null ? (float) $project->contracted_amount : null;
        $received = round((float) $project->amount_received, 2);
        $paid = $sums[ProjectPayment::DIRECTION_OUT] ?? 0.0;
        $expenses = $sums[ProjectPayment::DIRECTION_EXPENSE] ?? 0.0;
        $spent = round($paid + $expenses, 2);
        $variance = $budget !== null ? round($spent - $budget, 2) : null;
        $adminFee = $project->admin_fee !== null ? (float) $project->admin_fee : null;
        $refunded = round(abs((float) $project->payments()
            ->where('direction', ProjectPayment::DIRECTION_IN)
            ->where('adjustment_type', ProjectPayment::ADJUSTMENT_REFUND)
            ->sum('amount')), 2);

        return [
            'gift' => $gift !== null ? round($gift, 2) : null,
            'admin_fee' => $adminFee,
            'net_donation' => $gift !== null ? round($gift - ($adminFee ?? 0), 2) : null,
            'budget' => $budget,
            'received' => $received,
            'refunded' => $refunded,
            'committed' => $committed,
            'paid' => $paid,
            'expenses' => $expenses,
            'spent' => $spent,
            'gap' => $budget !== null ? max(0.0, round($budget - $received, 2)) : null,
            'to_pay' => $committed !== null ? max(0.0, round($committed - $paid, 2)) : null,
            'variance' => $variance,
            'variance_share' => $budget !== null && $budget > 0 ? round($variance / $budget, 4) : null,
            'balance' => round($received - $spent, 2),
            'currency' => $project->currency ?? 'USD',
        ];
    }

    /**
     * Whether the figures need explaining before Finance signs them off:
     * spending beyond the budget by more than the threshold
     * (config wms.variance_threshold), or money left over or short.
     *
     * @param  array<string, mixed>  $figures
     */
    public static function needsExplanation(array $figures): bool
    {
        $threshold = (float) config('wms.variance_threshold', 0.10);

        return abs((float) $figures['balance']) >= 0.01
            || ($figures['variance_share'] !== null && abs((float) $figures['variance_share']) > $threshold);
    }
}
