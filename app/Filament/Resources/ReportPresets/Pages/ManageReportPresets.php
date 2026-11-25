<?php

declare(strict_types=1);

namespace App\Filament\Resources\ReportPresets\Pages;

use App\Domain\Report\Models\ReportPreset;
use App\Filament\Pages\Reports\NewReport;
use App\Filament\Resources\ReportPresets\ReportPresetResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageReportPresets extends ManageRecords
{
    protected static string $resource = ReportPresetResource::class;

    protected static ?string $title = 'Ready reports';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('New ready report')
                ->mutateDataUsing(fn (array $data): array => [...$data, 'kind' => ReportPreset::READY]),
            Action::make('newReport')
                ->label('New report')
                ->icon('heroicon-o-document-chart-bar')
                ->url(NewReport::getUrl()),
        ];
    }
}
