<?php

declare(strict_types=1);

namespace App\Domain\Lifecycle\Support;

/**
 * The fifteen Common Sub-Phases, each belonging to one Main Phase (the
 * client's "PMS Phases" workbook, 1 December 2026). Values and labels are
 * the CRS's own (its ProjectSubPhase enum).
 *
 * Two of them, Issues & Holds Management and Issues & Change Control,
 * list kinds of problem rather than steps; in WMS an open problem shows
 * as On Hold or Returned on the step the well is at, with its reason.
 */
enum LifecycleSubPhase: string
{
    case RegistrationIntake = 'registration_intake';
    case AssessmentFeasibility = 'assessment_feasibility';
    case ReviewApproval = 'review_approval';
    case IssuesHoldsManagement = 'issues_holds_management';
    case SetupConfiguration = 'setup_configuration';
    case AssignmentResourceAllocation = 'assignment_resource_allocation';
    case FundingReadiness = 'funding_readiness';
    case ImplementationDelivery = 'implementation_delivery';
    case MonitoringReporting = 'monitoring_reporting';
    case IssuesChangeControl = 'issues_change_control';
    case CompletionVerification = 'completion_verification';
    case FinancialReconciliationFinalReporting = 'financial_reconciliation_final_reporting';
    case ClosureReviewApproval = 'closure_review_approval';
    case RecordsRetentionAccess = 'records_retention_access';
    case SustainabilityFollowUp = 'sustainability_follow_up';

    public function label(): string
    {
        return match ($this) {
            self::RegistrationIntake => 'Registration & Intake',
            self::AssessmentFeasibility => 'Assessment & Feasibility',
            self::ReviewApproval => 'Review & Approval',
            self::IssuesHoldsManagement => 'Issues & Holds Management',
            self::SetupConfiguration => 'Setup & Configuration',
            self::AssignmentResourceAllocation => 'Assignment & Resource Allocation',
            self::FundingReadiness => 'Funding & Readiness',
            self::ImplementationDelivery => 'Implementation / Delivery',
            self::MonitoringReporting => 'Monitoring & Reporting',
            self::IssuesChangeControl => 'Issues & Change Control',
            self::CompletionVerification => 'Completion Verification',
            self::FinancialReconciliationFinalReporting => 'Financial Reconciliation & Final Reporting',
            self::ClosureReviewApproval => 'Closure Review & Approval',
            self::RecordsRetentionAccess => 'Records Retention & Access',
            self::SustainabilityFollowUp => 'Sustainability Follow-Up',
        };
    }

    /** The workbook's numbering, 1 to 15. */
    public function number(): int
    {
        return array_search($this, self::cases(), true) + 1;
    }

    public function phase(): LifecyclePhase
    {
        return match ($this) {
            self::RegistrationIntake, self::AssessmentFeasibility, self::ReviewApproval, self::IssuesHoldsManagement => LifecyclePhase::PreApproval,
            self::SetupConfiguration, self::AssignmentResourceAllocation, self::FundingReadiness => LifecyclePhase::Planning,
            self::ImplementationDelivery, self::MonitoringReporting, self::IssuesChangeControl => LifecyclePhase::Ongoing,
            self::CompletionVerification, self::FinancialReconciliationFinalReporting => LifecyclePhase::Completed,
            self::ClosureReviewApproval => LifecyclePhase::Closed,
            self::RecordsRetentionAccess => LifecyclePhase::Archived,
            self::SustainabilityFollowUp => LifecyclePhase::PostHandover,
        };
    }

    /** @return array<string, array<string, string>> Sub-phases grouped under their phase, for a select. */
    public static function groupedOptions(): array
    {
        $out = [];

        foreach (self::cases() as $sub) {
            $out[$sub->phase()->label()][$sub->value] = $sub->number().'. '.$sub->label();
        }

        return $out;
    }
}
