<?php

declare(strict_types=1);

namespace App\Filament\Resources\Implementers\Pages;

use App\Filament\Resources\Implementers\ImplementerResource;
use Filament\Resources\Pages\CreateRecord;

class CreateImplementer extends CreateRecord
{
    protected static string $resource = ImplementerResource::class;
}
