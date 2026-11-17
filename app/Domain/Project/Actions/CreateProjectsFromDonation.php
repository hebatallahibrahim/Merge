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
 * Projects usually open with no country: form items cover groups of
 * countries, so the destination cannot come from the gift itself. When it
 * does (one country, or the donor named it), they open already placed.
 */
final readonly class CreateProjectsFromDonation
{
    public function __construct(
        private ProjectIdGenerator $ids,
        private InitialiseEngineeringStages $engineering,
        private AssignCountry $assignCountry,
    ) {}

    /**
     * @param  bool  $place  False only for a test gift that asked for its wells
     *                       to wait for a location, whatever the item names.
     * @return Collection<int, Project>
     */
    public function handle(Donation $donation, ?Country $country = null, bool $place = true): Collection
    {
        $item = $donation->sponsorshipItem;

        // Water truck refills and similar sit on the same catalogue but
        // are not delivery projects.
        if ($item !== null && ! $item->creates_project) {
            return collect();
        }

        // The same on every path: "Create projects" on a donation entered
        // by hand knew nothing of the country and left a well to be placed
        // that the same gift, arriving from the CRM, would have placed.
        if ($place) {
            $country ??= ($item?->hasSingleCountry() ? $item->countries()->first() : null)
                ?? $donation->preferredCountry;
        }

        return DB::transaction(function () use ($donation, $country, $item) {
            $projects = collect();

            // Only the wells still missing: "Create projects" can be pressed
            // again on a donation that already opened some, and a gift for
            // two wells must stay two projects. Cancelled ones count, since
            // their funds were moved on rather than freed for a new well.
            $existing = Project::where('donation_id', $donation->getKey())->lockForUpdate()->count();
            $missing = max(1, (int) $donation->quantity) - $existing;

            // Only what the wells already open have not taken is shared out,
            // in whole cents with the remainder on the last. Dividing the
            // whole gift again after its quantity was raised gave out more
            // than was given, and thirds lost a cent.
            $allocated = (float) Project::where('donation_id', $donation->getKey())->sum('amount_received');
            $cents = max(0, (int) round(((float) $donation->amount - $allocated) * 100));
            $eachCents = $missing > 0 ? intdiv($cents, $missing) : 0;

            for ($i = 0; $i < $missing; $i++) {
                $amountEach = ($eachCents + ($i === $missing - 1 ? $cents - $eachCents * $missing : 0)) / 100;

                $project = Project::create([
                    'project_id' => $this->ids->generate(),
                    'donation_id' => $donation->getKey(),
                    'well_type_id' => $item?->well_type_id,
                    'currency' => $donation->currency,
                    'amount_received' => $amountEach,
                    'dedication' => $donation->dedication,
                ]);

                $this->engineering->handle($project);

                // The donor already said where (or the item allows only one
                // country), so the well moves on to Country assigned as if
                // the team had chosen it. Left at Gift received with a
                // country set, it asked for a location it already had.
                // Quiet: the gift's own announcement already names the
                // country, and the CRM heard nothing extra before either.
                if ($country !== null) {
                    $project = $this->assignCountry->handle(
                        $project,
                        $country,
                        AssignCountry::DIRECT,
                        note: 'Placed on arrival: the gift named the country.',
                        announce: false,
                    );
                }

                $projects->push($project);
            }

            return $projects;
        });
    }
}
