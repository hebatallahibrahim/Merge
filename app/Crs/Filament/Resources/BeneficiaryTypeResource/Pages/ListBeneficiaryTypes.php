<?php

namespace App\Crs\Filament\Resources\BeneficiaryTypeResource\Pages;

use App\Crs\Filament\Resources\BeneficiaryTypeResource;
use App\Crs\Filament\Support\Actions\FormModalActions;
use App\Crs\Filament\Support\ActionBars\Presets\ResetTableSearchAction;
use App\Crs\Filament\Support\Pages\Concerns\HasPageChrome;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use Filament\Actions;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;

class ListBeneficiaryTypes extends ListRecords
{
    use HasPageChrome;
    use HasCustomBreadcrumbs;

    protected static string $resource = BeneficiaryTypeResource::class;

    public function getHeading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return 'Create Your Beneficiaries Type';
    }

    public function getSubheading(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return 'So you can list all of your beneficiaries type here';
    }

    protected function getHeaderActions(): array
    {

        return [
            FormModalActions::forCreate(CreateAction::make())
                ->label('Add New Beneficiaries type')
                ->modalHeading('Add New Beneficiaries type')
                ->modalWidth('lg')
                ->createAnother(false)
                ->icon('heroicon-m-plus'),
            ResetTableSearchAction::make(),
        ];
    }

    public function getFooter(): View|null
    {
        return view('crs.filament.components.select-all');
    }

}
