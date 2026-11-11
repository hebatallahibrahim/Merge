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
 * The answer to the choose-location email (6 November 2026).
 *
 * Taken straight away: the project moves to Country assigned with the
 * province, village and GPS point given, recorded as chosen by whoever
 * the email went to, and the team is told.
 */
final readonly class RecordChosenLocation
{
    public function __construct(
        private AssignCountry $assignCountry,
        private TeamNotifier $notifier,
    ) {}

    public function handle(
        LocationRequest $request,
        Country $country,
        ?Region $region = null,
        ?string $newRegion = null,
        ?string $village = null,
        ?float $latitude = null,
        ?float $longitude = null,
    ): Project {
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

        $project = DB::transaction(function () use ($request, $country, $region, $newRegion, $village, $latitude, $longitude): Project {
            // Two answers at once (a double click, a forwarded email) would
            // both find the link open, so it is read again under a lock and
            // the second one is turned away.
            $request = LocationRequest::whereKey($request->getKey())->lockForUpdate()->firstOrFail();

            if (($reason = $request->closedReason()) !== null) {
                throw LocationRequestRefused::closed($reason);
            }

            // Provinces are not all on file, so one can be typed in, as
            // from Choose location inside the app.
            if ($region === null && filled($newRegion)) {
                $region = Region::firstOrCreate(['country_id' => $country->getKey(), 'name' => trim($newRegion)]);
            }

            $project = $this->assignCountry->handle(
                project: $request->project,
                country: $country,
                method: AssignCountry::BY_EMAIL,
                region: $region,
                village: filled($village) ? trim($village) : null,
                note: "Chosen by {$request->recipient()} from the choose-location email.",
                latitude: $latitude,
                longitude: $longitude,
            );

            $request->forceFill(['used_at' => now()])->save();

            return $project;
        });

        $this->notifier->locationChosen($project, $request);

        return $project;
    }
}
