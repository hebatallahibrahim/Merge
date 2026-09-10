<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\Pages;

use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\Support\ProjectIdGenerator;
use App\Filament\Resources\Projects\ProjectResource;
use Filament\Resources\Pages\CreateRecord;

/**
 * Manual entry, for work that predates the system.
 *
 * The record is marked as manually entered rather than given an invented
 * gift, and gets the same engineering checklist as any other project so
 * its history can be filled in.
 */
class CreateProject extends CreateRecord
{
    protected static string $resource = ProjectResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['entry_source'] = 'manual';

        // The column is not nullable and the form leaves money optional,
        // so an empty field means zero rather than nothing.
        $data['amount_received'] = $data['amount_received'] ?? 0;
        $data['currency'] = $data['currency'] ?? 'USD';

        if (empty($data['project_id'])) {
            $data['project_id'] = app(ProjectIdGenerator::class)->generate(
                ! empty($data['country_id']) ? Country::find($data['country_id']) : null,
                ! empty($data['well_type_id']) ? WellType::find($data['well_type_id']) : null,
            );
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        app(InitialiseEngineeringStages::class)->handle($this->record);
    }
}
