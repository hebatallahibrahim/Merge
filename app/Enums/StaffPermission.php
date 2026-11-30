<?php

declare(strict_types=1);

namespace App\Enums;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\TechnicalChange;

/**
 * Grants an Administrator ticks on a staff member, on top of the role
 * ("roles and permissions: click on it if we want to give it to someone",
 * 25 November 2026). An Administrator has them all; a partner login none.
 *
 * Who signs each engineering gate, who decides each kind of change
 * request and who reopens an archived well were questions for the client
 * (the approval matrix). On 29 November 2026 the user chose to make them
 * ticks too, so the client sets them person by person. A new staff
 * member starts with the ticks their role had before (config/wms.php),
 * which the Administrator can then change.
 */
enum StaffPermission: string
{
    // Run reports, save drafts and see the reports you ran.
    case ViewReports = 'reports.view';

    // Make ready reports for everyone and see everyone's report history.
    case ManageReports = 'reports.manage';

    // Sign each engineering approval gate.
    case SignFeasibilityDecision = 'gates.feasibility_decision';
    case SignPermitsAndApprovals = 'gates.permits_and_approvals';
    case SignPostDrillingReview = 'gates.post_drilling_review';
    case SignTechnicalAcceptance = 'gates.technical_acceptance';
    case SignEngineeringClosure = 'gates.engineering_closure';

    // Decide each kind of change request.
    case DecideSiteChanges = 'changes.site';
    case DecideProjectTypeChanges = 'changes.project_type';
    case DecideDesignChanges = 'changes.design';
    case DecideScopeChanges = 'changes.scope';
    case DecideCostChanges = 'changes.cost';
    case DecideScheduleChanges = 'changes.schedule';
    case DecidePartnerChanges = 'changes.partner';
    case DecideOtherChanges = 'changes.other';

    // Reopen an archived project.
    case ReopenArchived = 'projects.reopen_archived';

    public function label(): string
    {
        return match ($this) {
            self::ViewReports => 'Run reports and save drafts',
            self::ManageReports => 'Make ready reports for everyone and see all history',
            self::ReopenArchived => 'Reopen an archived project',
            default => match ($this->group()) {
                'gates' => 'Sign: '.EngineeringStage::from($this->subject())->label(),
                'changes' => 'Decide: '.(TechnicalChange::TYPES[$this->subject()] ?? $this->subject()),
                default => $this->value,
            },
        };
    }

    /** The part before the dot: reports, gates, changes or projects. */
    public function group(): string
    {
        return strstr($this->value, '.', true);
    }

    /** The gate, change type or report right after the dot. */
    private function subject(): string
    {
        return substr($this->value, strlen($this->group()) + 1);
    }

    /** The headings the Staff form shows the ticks under, in order. */
    public const GROUPS = [
        'reports' => 'Reports',
        'gates' => 'Engineering approval gates',
        'changes' => 'Change requests',
        'projects' => 'Archived projects',
    ];

    /** @return array<string, string> */
    public static function options(?string $group = null): array
    {
        return collect(self::cases())
            ->filter(fn (self $p): bool => $group === null || $p->group() === $group)
            ->mapWithKeys(fn (self $p): array => [$p->value => $p->label()])
            ->all();
    }

    /** The tick that lets someone sign this gate, if the gate has one. */
    public static function forGate(EngineeringStage $stage): ?self
    {
        return self::tryFrom('gates.'.$stage->value);
    }

    /** The tick that lets someone decide this kind of change. */
    public static function forChange(?string $type): ?self
    {
        return self::tryFrom('changes.'.($type ?? 'other')) ?? self::DecideOtherChanges;
    }

    /**
     * The ticks a new staff member of this role starts with: who signed
     * and decided what before these were ticks (config/wms.php).
     *
     * @return list<string>
     */
    public static function defaultsFor(?UserRole $role): array
    {
        if ($role === null || $role === UserRole::Administrator || $role->isReadOnly()) {
            return [];
        }

        $granted = [];

        foreach ((array) config('wms.gate_approvers', []) as $gate => $roles) {
            if (in_array($role, (array) $roles, true) && ($p = self::tryFrom('gates.'.$gate))) {
                $granted[] = $p->value;
            }
        }

        foreach ((array) config('wms.change_approvers', []) as $type => $roles) {
            if (in_array($role, (array) $roles, true) && ($p = self::tryFrom('changes.'.$type))) {
                $granted[] = $p->value;
            }
        }

        if (in_array($role, (array) config('wms.archive_reopen_roles', []), true)) {
            $granted[] = self::ReopenArchived->value;
        }

        if (in_array($role, (array) config('wms.report_roles', []), true)) {
            $granted[] = self::ViewReports->value;
        }

        return $granted;
    }
}
