<?php

declare(strict_types=1);

namespace App\Filament\Resources\Donations\Pages;

use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Support\EditToolbar;
use Filament\Resources\Pages\EditRecord;

class EditDonation extends EditRecord
{
    use EditToolbar;

    protected static string $resource = DonationResource::class;
}
