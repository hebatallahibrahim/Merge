<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Engineering\Models\StageDeliverableDefinition;
use Filament\Widgets\Widget;

/**
 * Keeps the assumptions visible.
 *
 * Every item here is a working default we chose so the system runs, not
 * a decision the client made. Left on the dashboard on purpose:
 * provisional settings that nobody can see tend to become permanent.
 */
class ProvisionalSettings extends Widget
{
    protected string $view = 'filament.widgets.provisional-settings';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 99;

    /** Figures across every well, which are not a partner's to see. */
    public static function canView(): bool
    {
        return ! (auth()->user()?->isPartner() ?? false);
    }

    public function getViewData(): array
    {
        return [
            'items' => [
                [
                    'title' => 'Execution funding threshold',
                    // Funding stopped holding drilling on 5 November 2026, so
                    // the threshold now only names the funding status.
                    'current' => round(config('wms.execution_threshold', 0.7) * 100).'% of '
                        .str(config('wms.execution_threshold_basis', 'gross_contract_value'))
                            ->replace('_', ' ')->toString()
                        .'. It sets the "70% funded" status and its notice; it no longer holds drilling.',
                    'open' => 'Gross contract value, or net of processing fees?',
                ],
                [
                    // Since 29 November 2026 this is the client's own setting,
                    // not a default of ours: what is left is checking it.
                    'title' => 'Who signs gates and decides changes',
                    'current' => 'Each person\'s ticks on the Staff screen, started from their role\'s usual ones. Only Engineering and Administrators can mark a gate Not applicable.',
                    'open' => 'Check the ticks on the Staff screen match who really signs each gate and decides each kind of change request.',
                ],
                [
                    'title' => 'Stage deliverables',
                    'current' => StageDeliverableDefinition::where('is_provisional', true)->count()
                        .' provisional requirements derived from the engineering supplement',
                    'open' => 'The confirmed list: which documents, how many photographs, which test results.',
                ],
            ],
        ];
    }
}
