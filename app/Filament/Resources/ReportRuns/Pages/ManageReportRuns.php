<?php

declare(strict_types=1);

namespace App\Filament\Resources\ReportRuns\Pages;

use App\Filament\Pages\Reports\NewReport;
use App\Filament\Resources\ReportRuns\ReportRunResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;

class ManageReportRuns extends ManageRecords
{
    protected static string $resource = ReportRunResource::class;

    protected static ?string $title = 'Reports History';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newReport')
                ->label('New Report')
                ->icon('heroicon-o-document-plus')
                ->url(NewReport::getUrl()),
        ];
    }
}
