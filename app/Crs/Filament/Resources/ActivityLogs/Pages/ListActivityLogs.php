<?php

namespace App\Crs\Filament\Resources\ActivityLogs\Pages;

use App\Crs\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Crs\Filament\Support\Pages\Concerns\HasPageChrome;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\View\View;

class ListActivityLogs extends ListRecords
{
    use HasPageChrome;
    use HasCustomBreadcrumbs;

    protected static string $resource = ActivityLogResource::class;


    protected string $view = 'crs.filament.resources.activity-logs.list-activity-logs';

    public function getTitle(): string
    {
        return 'Activity Log';
    }

    public function getSubheading(): ?string
    {
        $this->getTableRecords();

        return $this->getAllTableRecordsCount() . ' Activity Logs';
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),

            'created' => Tab::make('Created')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('description', 'created')),

            'updated' => Tab::make('Updated')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('description', 'updated')),

            'deleted' => Tab::make('Deleted')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('description', 'deleted')),

            'login' => Tab::make('Login')
                ->modifyQueryUsing(fn(Builder $query) => $query->whereIn('description', ['login', 'logged in'])),

            'logout' => Tab::make('Logout')
                ->modifyQueryUsing(fn(Builder $query) => $query->whereIn('description', ['logout', 'logged out'])),
        ];
    }
}
