<?php

namespace App\Crs\Enums;

use Filament\Support\Contracts\HasLabel;

enum ProjectSubPhase: string implements HasLabel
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

    public function getLabel(): string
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

    public function phase(): ProjectStatus
    {
        return match ($this) {
            self::RegistrationIntake, self::AssessmentFeasibility, self::ReviewApproval, self::IssuesHoldsManagement => ProjectStatus::PreApproval,
            self::SetupConfiguration, self::AssignmentResourceAllocation, self::FundingReadiness => ProjectStatus::Planned,
            self::ImplementationDelivery, self::MonitoringReporting, self::IssuesChangeControl => ProjectStatus::Ongoing,
            self::CompletionVerification, self::FinancialReconciliationFinalReporting => ProjectStatus::Completed,
            self::ClosureReviewApproval => ProjectStatus::Closed,
            self::RecordsRetentionAccess => ProjectStatus::Archived,
            self::SustainabilityFollowUp => ProjectStatus::PostHandoverFollowUp,
        };
    }

    public static function optionsFor(ProjectStatus|string|null $phase): array
    {
        $options = [];

        foreach (self::cases() as $subPhase) {
            if ($subPhase->phase()->value === ($phase instanceof ProjectStatus ? $phase->value : $phase)) {
                $options[$subPhase->value] = $subPhase->getLabel();
            }
        }

        return $options;
    }

    public static function onlyOption(ProjectStatus|string|null $phase): ?string
    {
        $options = self::optionsFor($phase);

        return count($options) === 1 ? array_key_first($options) : null;
    }
}
