<?php

declare(strict_types=1);

namespace App\Domain\Project\States;

/** A partner or field office has been chosen. Contracting comes next. */
final class ImplementerAssigned extends ProjectState
{
    public static string $name = 'implementer_assigned';

    public function label(): string
    {
        return 'Partner Assigned';
    }

    /**
     * Virtuous already holds wells at this value, and its Well Status
     * field may be a fixed list, so the CRM keeps the original wording.
     */
    public function crmLabel(): string
    {
        return 'Implementer Assigned';
    }

    public function color(): string
    {
        return 'info';
    }
}
