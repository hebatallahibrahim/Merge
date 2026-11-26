<?php

namespace App\Crs\Filament\Resources\StandaloneResource\Pages;

use App\Crs\Filament\Resources\ProjectResource\Widgets\ProjectStatusReport;
use App\Crs\Filament\Resources\StandaloneResource;
use Filament\Resources\Pages\Page;

class Dashboard extends Page
{

    protected static string $resource = StandaloneResource::class;
    protected string $view = 'crs.filament.resources.standalone-resource.pages.dashboard';

    protected function getHeaderWidgets(): array
    {
        // return parent::getHeaderWidgets();
        return [
            // ProjectStatusReport::class,
        ];
    }
}
