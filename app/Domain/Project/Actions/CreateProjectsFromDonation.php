<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Donation\Models\Donation;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Support\ProjectIdGenerator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns one donation into the projects it funds.
 *
 * A gift for five wells creates five independent projects, each with its
 * own permanent identifier, country, partner, contract and reports. The
 * quantity on the donation form is what splits them.
 *
 * Projects open with no country: form items cover groups of countries,
 * so the destination cannot come from the gift itself.
 */
final readonly class CreateProjectsFromDonation
{
    public function __construct(
        private ProjectIdGenerator $ids,
        private InitialiseEngineeringStages $engineering,
    ) {
    }

    /** @return Collection<int, Project> */
    public function handle(Donation $donation, ?Country $country = null): Collection
    {
        $item = $donation->sponsorshipItem;

        // Water truck refills and similar sit on the same catalogue but
        // are not delivery projects.
        if ($item !== null && ! $item->creates_project) {
            return collect();
        }

        return DB::transaction(function () use ($donation, $country, $item) {
            $projects = collect();
            $amountEach = $donation->amountPerProject();

            for ($i = 0; $i < max(1, $donation->quantity); $i++) {
                $project = Project::create([
                    'project_id' => $this->ids->generate(
                        $country ?? $donation->preferredCountry,
                        $item?->wellType,
                    ),
                    'donation_id' => $donation->getKey(),
                    'well_type_id' => $item?->well_type_id,
                    'country_id' => $country?->getKey(),
                    'currency' => $donation->currency,
                    'amount_received' => $amountEach,
                    'dedication' => $donation->dedication,
                    'country_assignment_method' => $country !== null ? 'direct' : null,
                    'country_assigned_at' => $country !== null ? now() : null,
                ]);

                $this->engineering->handle($project);

                $projects->push($project);
            }

            return $projects;
        });
    }
}
