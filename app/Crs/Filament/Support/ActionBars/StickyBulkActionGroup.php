<?php

namespace App\Crs\Filament\Support\ActionBars;

use Filament\Actions\BulkActionGroup;

final class StickyBulkActionGroup extends BulkActionGroup
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->labeledFrom()->view('crs.filament.components.sticky-bulk-actions');
    }
}
