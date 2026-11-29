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
                    'current' => round(config('wms.execution_threshold', 0.7) * 100).'% of '
                        .str(config('wms.execution_threshold_basis', 'gross_contract_value'))
                            ->replace('_', ' ')->toString(),
                    'open' => 'Gross contract value, or net of processing fees?',
                ],
                [
                    'title' => 'Engineering approval authority',
                    'current' => 'Ticked per person on the Staff screen. New staff start with their role\'s usual ticks: Engineering signs the technical gates, Operations shares permits and closure.',
                    'open' => 'Tick who signs each gate and decides each kind of change request (Staff screen).',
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
