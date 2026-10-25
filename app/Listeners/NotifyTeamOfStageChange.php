<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Project\Events\ProjectStageAdvanced;
use App\Notifications\TeamNotifier;

/** Every stage change goes through the transitioner, so this sees them all. */
final readonly class NotifyTeamOfStageChange
{
    public function __construct(private TeamNotifier $notifier) {}

    public function handle(ProjectStageAdvanced $event): void
    {
        $this->notifier->stageChanged($event->project, $event->from, $event->to);
    }
}
