<?php

namespace App\Crs\Filament\Resources\SavedReportTypes\Pages;

use App\Crs\Filament\Pages\ProjectsReport;
use App\Crs\Filament\Support\Actions\FormModalActions;
use App\Crs\Filament\Support\ActionBars\Presets\ResetTableSearchAction;
use App\Crs\Filament\Support\ActionBars\Presets\PageLinkAction;

use App\Crs\Filament\Resources\SavedReportTypes\SavedReportTypeResource;
use App\Crs\Filament\Support\Pages\Concerns\HasPageChrome;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use Filament\Actions\CreateAction;
use Filament\Panel\Concerns\HasBreadcrumbs;
use Filament\Resources\Pages\ManageRecords;

class ManageSavedReportTypes extends ManageRecords
{
    use HasPageChrome;
    use HasCustomBreadcrumbs;
    protected static string $resource = SavedReportTypeResource::class;
    protected ?string $heading = 'Ready Reports';
    protected ?string $subheading = 'Manage global system templates and your private ready report configurations.';

    public function getBreadcrumb(): ?string
    {
        return 'List';
    }

    protected function getHeaderActions(): array
    {
        return [
            FormModalActions::forCreate(CreateAction::make())
                ->label('New Ready Report')
                ->createAnother(false)
                ->icon('heroicon-o-plus')
                ->extraAttributes(['class' => 'fi-action-bar-divider-after'], merge: true),
            PageLinkAction::make('newReport', ProjectsReport::class, 'New Report', 'heroicon-o-document-plus'),
            ResetTableSearchAction::make(),
        ];
    }
}
