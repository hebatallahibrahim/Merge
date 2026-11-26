<?php

namespace App\Crs\Filament\Resources\GoalResource\Pages;

use App\Crs\Filament\Resources\GoalResource;
use App\Crs\Filament\Support\Actions\FormModalActions;
use App\Crs\Filament\Support\ActionBars\Presets\ResetTableSearchAction;
use App\Crs\Filament\Support\Pages\Concerns\HasPageChrome;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use Filament\Actions;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListGoals extends ListRecords
{
    use HasPageChrome;
    use HasCustomBreadcrumbs;
    protected static string $resource = GoalResource::class;

    public function getHeading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return 'Set Your Goal';
    }

    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return 'So you can list all of your goals here';
    }

    protected function getHeaderActions(): array
    {
        return [
            FormModalActions::forCreate(CreateAction::make())
                ->label('Add New Goal')
                ->icon('heroicon-m-plus')
                ->modalHeading('Add New Goal')
                ->modalWidth('lg')
                ->createAnother(false),
            ResetTableSearchAction::make(),
        ];
    }
}
