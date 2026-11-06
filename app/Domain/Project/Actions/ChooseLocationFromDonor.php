<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Exceptions\LocationRequestRefused;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\LocationRequest;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\Region;
use App\Notifications\TeamNotifier;
use Illuminate\Support\Facades\DB;

/**
 * The donor's answer to the choose-location email (6 November 2026).
 *
 * Taken straight away, as if the donor had named the country with the
 * gift: the project moves to Country assigned, recorded as the donor's
 * choice, and the team is told.
 */
final readonly class ChooseLocationFromDonor
{
    public function __construct(
        private AssignCountry $assignCountry,
        private TeamNotifier $notifier,
    ) {}

    public function handle(LocationRequest $request, Country $country, ?Region $region = null): Project
    {
        if (($reason = $request->closedReason()) !== null) {
            throw LocationRequestRefused::closed($reason);
        }

        if (! $request->countries()->contains('id', $country->getKey())) {
            throw LocationRequestRefused::countryNotOffered();
        }

        // A province from another country would put the well nowhere.
        if ($region !== null && $region->country_id !== $country->getKey()) {
            $region = null;
        }

        $project = DB::transaction(function () use ($request, $country, $region): Project {
            $project = $this->assignCountry->handle(
                project: $request->project,
                country: $country,
                method: AssignCountry::DIRECT,
                region: $region,
                note: "Chosen by the donor from the email sent to {$request->email}.",
            );

            $request->forceFill(['used_at' => now()])->save();

            return $project;
        });

        $this->notifier->donorChoseLocation($project, $request);

        return $project;
    }
}
