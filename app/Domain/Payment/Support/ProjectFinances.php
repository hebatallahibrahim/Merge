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
 * Everything is in the well's own currency. Mixing currencies across
 * wells is still a question for the client.
 */
final class ProjectFinances
{
    /**
     * @return array{gift: ?float, admin_fee: ?float, budget: ?float, received: float, committed: ?float,
     *               paid: float, expenses: float, spent: float, gap: ?float, to_pay: ?float,
     *               variance: ?float, variance_share: ?float, balance: float, currency: string}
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

        return [
            'gift' => $gift !== null ? round($gift, 2) : null,
            'admin_fee' => $project->admin_fee !== null ? (float) $project->admin_fee : null,
            'budget' => $budget,
            'received' => $received,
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
