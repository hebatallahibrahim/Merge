<?php

namespace App\Crs\Filament\Resources\ReportHistories\Pages;

use App\Crs\Filament\Pages\ProjectsReport;
use App\Crs\Filament\Support\ActionBars\Presets\PageLinkAction;
use App\Crs\Filament\Support\ActionBars\Presets\ResetTableSearchAction;

use App\Crs\Filament\Resources\ReportHistories\ReportHistoryResource;
use App\Crs\Filament\Support\Pages\Concerns\HasPageChrome;
use App\Crs\Filament\Support\Pages\Concerns\RendersWindowCards;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Models\ReportHistory;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\On;

class ManageReportHistories extends ManageRecords
{
    use HasPageChrome;
    use HasCustomBreadcrumbs;
    use RendersWindowCards;
    protected static string $resource = ReportHistoryResource::class;
    protected ?string $heading = 'Reports History';




    public function getBreadcrumb(): ?string
    {
        return 'List';
    }
    public function getSubheading(): ?string
    {
        return 'Audit trail of all generated reports, applied filters, and user activities.';
    }
    protected function getHeaderActions(): array
    {
        return [
            PageLinkAction::make('newReport', ProjectsReport::class, 'New Report', 'heroicon-o-document-plus')
                ->extraAttributes(['class' => 'fi-action-bar-divider-after'], merge: true),
            ResetTableSearchAction::make(),
        ];
    }


    public array $openReportWindows = [];
    public function openHistoryWindow(int $historyId): void
    {
        $history = ReportHistory::find($historyId);

        // || $history->user_id !== auth()->id()
        if (!$history) {
            Notification::make()->title('Report history not found')->danger()->send();
            return;
        }

        // Enforce the 4-window limit
        if (count($this->openReportWindows) >= 4) {
            Notification::make()
                ->title('Maximum Windows Reached')
                ->body('You can open a maximum of 4 report windows at the same time.')
                ->warning()
                ->send();
            return;
        }

        $windowId = 'win-' . Str::random(8);

        // Push snapshot into open windows array using the exact structure ReportWindowCard expects
        $this->openReportWindows[$windowId] = [
            'id' => $windowId,
            'title' => $history->title,
            'filters' => $history->filters ?? [],
            'selected_columns' => $history->selected_columns ?? [],
        ];

        $this->renderWindowCards();

        // Notification::make()->title('Report window opened successfully')->success()->send();
    }

    #[On('close-window')]
    public function closeReportWindow(string $windowId): void
    {
        unset($this->openReportWindows[$windowId]);
        $this->renderWindowCards();
        // Notification::make()
        //     ->title('Report window closed')
        //     ->info()
        //     ->send();
    }

    public function getFooter(): View|null
    {
        return view('crs.filament.report-history.footer', [
            'openReportWindows' => $this->openReportWindows,
        ]);
    }

    protected function windowCardsView(): View
    {
        return view('crs.filament.windows.report-cards', ['openReportWindows' => $this->openReportWindows]);
    }
}
