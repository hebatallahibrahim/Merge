<?php

namespace App\Crs\Filament\Resources\UserResource\Pages;

use App\Crs\Filament\Resources\Roles\RoleResource;
use App\Crs\Filament\Resources\UserResource;
use App\Crs\Filament\Support\ActionBars\Presets\PageLinkAction;
use App\Crs\Filament\Support\ActionBars\Presets\ResetTableSearchAction;
use App\Crs\Filament\Support\Pages\Concerns\HasPageChrome;
use App\Crs\Filament\Traits\HasCustomBreadcrumbs;
use App\Crs\Filament\Traits\HasSuccessModal;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Model;

class ListUsers extends ListRecords
{
    use HasPageChrome;
    use HasCustomBreadcrumbs;
    use HasSuccessModal; // 2. Apply the trait to inject the modal on ListUsers page
    protected static string $resource = UserResource::class;

    public ?Model $record = null;

    public function getHeading(): string
    {
        return 'Get Your People Permissions';
    }

    public function getSubheading(): ?string
    {
        return 'Considering the permissions of individuals involved';
    }
    public function getSuccessModalSubtitle(): string
    {
        return 'You can view it from users tab';
    }

    protected function getHeaderActions(): array
    {
        return [
            UserResource::createUserAction(),
            PageLinkAction::make('manageRoles', RoleResource::class, 'Manage Roles', 'heroicon-o-shield-check'),
            ResetTableSearchAction::make(),
        ];
    }
}
