<?php

declare(strict_types=1);

namespace App\Domain\Lifecycle\Support;

use App\Enums\UserRole;
use Closure;

/**
 * One Program-Specific Step under a Common Sub-Phase.
 *
 * An automatic step is judged from what the system records (its rule);
 * a manual step is ticked by the role responsible, because nothing in the
 * system marks it. A tracking step (monitoring, reporting) is followed
 * but does not hold the well's position: the work goes on while it runs.
 */
final readonly class LifecycleStep
{
    /**
     * @param  (Closure(ProjectFacts): ?StepStatus)|null  $rule  null for a manual step
     * @param  (Closure(UserRole): bool)|null  $manualBy  who may tick a manual step
     */
    public function __construct(
        public string $key,
        public string $label,
        public LifecycleSubPhase $subPhase,
        public string $trigger,
        public ?Closure $rule = null,
        public ?Closure $manualBy = null,
        public string $manualRole = '',
        public bool $tracking = false,
    ) {}

    public function isManual(): bool
    {
        return $this->rule === null && $this->manualBy !== null;
    }

    public function phase(): LifecyclePhase
    {
        return $this->subPhase->phase();
    }

    public function mayTick(?UserRole $role): bool
    {
        if ($role === null || $role->isReadOnly() || ! $this->isManual()) {
            return false;
        }

        return $role === UserRole::Administrator || ($this->manualBy)($role);
    }
}
