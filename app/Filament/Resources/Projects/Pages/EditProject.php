<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Support\EditToolbar;
use Filament\Resources\Pages\EditRecord;

class EditProject extends EditRecord
{
    use EditToolbar;

    protected static string $resource = ProjectResource::class;
}
