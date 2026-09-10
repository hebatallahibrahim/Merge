<?php

declare(strict_types=1);

namespace App\Domain\Project\Events;

use App\Domain\Project\Models\Project;
use App\Domain\Project\States\ProjectState;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Raised after a project moves between stages.
 *
 * The domain does not know the CRM exists. The integration layer
 * subscribes to this and decides what, if anything, to push.
 */
final class ProjectStageAdvanced
{
    use Dispatchable;

    public function __construct(
        public readonly Project $project,
        public readonly ?ProjectState $from,
        public readonly ProjectState $to,
    ) {
    }
}
