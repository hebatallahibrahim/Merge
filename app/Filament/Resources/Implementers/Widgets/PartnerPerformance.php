<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\Widgets;

use App\Domain\Implementer\Models\Implementer;
use App\Domain\Implementer\Support\PartnerScorecard;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;

/**
 * The partner's performance indicators, on its own page. Each figure
 * shows what it was worked out from; there is no ranking against other
 * partners (PartnerScorecard).
 */
class PartnerPerformance extends StatsOverviewWidget
{
    public ?Model $record = null;

    protected ?string $heading = 'Performance';

    protected ?string $description = 'Indicators from this partner\'s wells. Not a ranking: compare over time, not between partners, until the data is reliable.';

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        if (! $this->record instanceof Implementer) {
            return [];
        }

        return array_map(
            fn (array $row): Stat => Stat::make($row['label'], $row['value'])->description($row['basis']),
            PartnerScorecard::for($this->record),
        );
    }

    /** The charity's own assessment, not shown to partner logins. */
    public static function canView(): bool
    {
        return ! (auth()->user()?->isPartner() ?? true);
    }
}
