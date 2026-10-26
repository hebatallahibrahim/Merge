<?php

declare(strict_types=1);

namespace App\Domain\Project\Actions;

use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\Region;
use App\Domain\Project\States\CountryAssigned;
use App\Domain\Project\Support\ProjectIdGenerator;
use App\Domain\Project\Support\ProjectTransitioner;
use App\Domain\WaitingList\Models\WaitingListEntry;
use Illuminate\Support\Facades\Auth;

/**
 * Decides where a project will be built.
 *
 * Three routes, all recorded so the choice can be explained later:
 * the donor named a country, a programme manager assigned one, or the
 * waiting list supplied one.
 *
 * The project code (CRS format) does not carry the country, so it stays
 * as it is; only a project still holding an old PEN- placeholder gets
 * its permanent code here.
 */
final readonly class AssignCountry
{
    public const DIRECT = 'direct';

    public const BY_MANAGER = 'assigned_by_manager';

    public const WAITING_LIST = 'waiting_list';

    public function __construct(
        private ProjectTransitioner $transitioner,
        private ProjectIdGenerator $ids,
    ) {}

    public function handle(
        Project $project,
        Country $country,
        string $method = self::BY_MANAGER,
        ?Region $region = null,
        ?string $village = null,
        ?string $note = null,
    ): Project {
        return $this->transitioner->transition(
            project: $project,
            target: CountryAssigned::class,
            note: $note,
            sideEffects: function (Project $project) use ($country, $method, $region, $village) {
                $project->forceFill([
                    'country_id' => $country->getKey(),
                    'region_id' => $region?->getKey(),
                    'village' => $village,
                    'country_assignment_method' => $method,
                    'country_assigned_by' => Auth::id(),
                    'country_assigned_at' => now(),
                    // Codes no longer depend on the country. Projects made
                    // before that still carry a PEN- placeholder, which is
                    // replaced here, once.
                    'project_id' => str_starts_with($project->project_id, 'PEN-')
                        ? $this->ids->generate()
                        : $project->project_id,
                ])->save();
            },
        );
    }

    /** Takes the next country from the prioritised waiting list. */
    public function fromWaitingList(Project $project, ?string $note = null): ?Project
    {
        $entry = WaitingListEntry::nextFor($project->wellType);

        if ($entry === null) {
            return null;
        }

        return $this->handle(
            project: $project,
            country: $entry->country,
            method: self::WAITING_LIST,
            note: $note ?? "Assigned from waiting list (priority {$entry->priority}).",
        );
    }
}
