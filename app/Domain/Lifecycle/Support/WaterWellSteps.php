<?php

declare(strict_types=1);

namespace App\Domain\Lifecycle\Support;

use App\Domain\Engineering\Models\EngineeringStage as E;
use App\Domain\Engineering\Models\ProjectEngineeringStage as PES;
use App\Domain\Project\Models\PaymentStatus;
use App\Domain\Report\Models\ProjectReport;
use App\Enums\UserRole;
use Closure;

/**
 * The Water Wells steps of the Unified Program Lifecycle Structure, in
 * the order and with the names of the client's "PMS Phases" workbook
 * (1 December 2026, sheet 1, column "Water Wells – Steps").
 *
 * Each step says what completes it. Most are read from what the system
 * already records; eight have nothing to read from and are ticked by
 * the role responsible. Stakeholder voting and the Virtuous link are
 * phase two, so they show as Not applicable until they exist.
 *
 * Sub-phases 4 and 10 (Issues & Holds Management, Issues & Change
 * Control) list kinds of problem, not steps: an open blocker shows as On
 * Hold on the step the well is at, with its reason.
 */
final class WaterWellSteps
{
    /** @var list<LifecycleStep>|null */
    private static ?array $steps = null;

    /** @return list<LifecycleStep> */
    public static function all(): array
    {
        return self::$steps ??= self::build();
    }

    public static function find(?string $key): ?LifecycleStep
    {
        foreach (self::all() as $step) {
            if ($step->key === $key) {
                return $step;
            }
        }

        return null;
    }

    /** @return array<string, string> step key => "Sub-phase › Step", for a select */
    public static function options(): array
    {
        return collect(self::all())->mapWithKeys(fn (LifecycleStep $s): array => [$s->key => $s->subPhase->label().' › '.$s->label])->all();
    }

    /** @return list<LifecycleStep> */
    private static function build(): array
    {
        $S = LifecycleSubPhase::class;
        $ops = fn (UserRole $r): bool => $r->managesProjects();
        $eng = fn (UserRole $r): bool => $r->approvesEngineering();

        return [
            // 1. Registration & Intake
            new LifecycleStep('ww_donation_intake', 'Donation Intake', $S::RegistrationIntake, 'The gift is recorded (a well entered by hand has none).',
                fn (ProjectFacts $f) => $f->project->donation_id !== null || $f->project->entry_source !== 'manual'
                    ? StepStatus::Completed : StepStatus::NotApplicable),
            new LifecycleStep('ww_project_creation', 'Automatic Project Creation', $S::RegistrationIntake, 'The well is opened in the system.',
                fn () => StepStatus::Completed),
            new LifecycleStep('ww_project_id', 'Project ID Generation', $S::RegistrationIntake, 'The well has its permanent Project ID.',
                fn (ProjectFacts $f) => filled($f->project->project_id) ? StepStatus::Completed : null),
            new LifecycleStep('ww_project_data', 'Project Data Collection', $S::RegistrationIntake, 'The well type is set on the project.',
                fn (ProjectFacts $f) => $f->project->well_type_id !== null ? StepStatus::Completed : null),

            // 2. Assessment & Feasibility
            new LifecycleStep('ww_location', 'Country / Location Assignment', $S::AssessmentFeasibility, 'A country and location are assigned (Location Assigned).',
                fn (ProjectFacts $f) => $f->project->country_id !== null && $f->stageOrder >= 1 ? StepStatus::Completed : null),
            new LifecycleStep('ww_site_assessment', 'Site / Engineering Assessment', $S::AssessmentFeasibility, 'Engineering stages 1 and 2 are approved.',
                self::stages(E::ProjectDesign, E::FieldAssessment)),
            new LifecycleStep('ww_hydrogeological', 'Hydrogeological Feasibility', $S::AssessmentFeasibility, 'Engineering stages 3 and 4 are approved.',
                self::stages(E::ExistingSourcesReview, E::HydrogeologicalSurvey)),
            new LifecycleStep('ww_permit_requirements', 'Permit Requirements Review', $S::AssessmentFeasibility, 'Ticked by Engineering.',
                manualBy: $eng, manualRole: 'Engineering'),
            new LifecycleStep('ww_technical_requirements', 'Technical Requirements Review', $S::AssessmentFeasibility, 'Ticked by Engineering.',
                manualBy: $eng, manualRole: 'Engineering'),

            // 3. Review & Approval
            new LifecycleStep('ww_preliminary_approval', 'Preliminary Technical Approval', $S::ReviewApproval, 'The Technical Feasibility Decision gate (stage 5) is approved.',
                self::stages(E::FeasibilityDecision)),
            new LifecycleStep('ww_initial_approval', 'Initial Project Approval', $S::ReviewApproval, 'Ticked by Operations.',
                manualBy: $ops, manualRole: 'Operations'),
            new LifecycleStep('ww_stakeholder_voting', 'Stakeholder Review / Voting (when required)', $S::ReviewApproval, 'Phase two: voting is not built yet.',
                fn () => StepStatus::NotApplicable),
            new LifecycleStep('ww_approval_decision', 'Project Approval Decision', $S::ReviewApproval, 'Ticked by Operations.',
                manualBy: $ops, manualRole: 'Operations'),

            // 5. Setup & Configuration
            new LifecycleStep('ww_scope_setup', 'Project Scope & Setup', $S::SetupConfiguration, 'Ticked by Operations.',
                manualBy: $ops, manualRole: 'Operations'),
            new LifecycleStep('ww_project_preparation', 'Project Preparation', $S::SetupConfiguration, 'Ticked by Operations.',
                manualBy: $ops, manualRole: 'Operations'),
            new LifecycleStep('ww_technical_plan', 'Technical Plan / Preliminary Design', $S::SetupConfiguration, 'Engineering stage 7 (Preliminary Design) is approved.',
                self::stages(E::PreliminaryDesign)),
            new LifecycleStep('ww_permit_planning', 'Permit Planning', $S::SetupConfiguration, 'Work starts on the Permits & Regulatory Approvals gate (stage 6).',
                self::started(E::PermitsAndApprovals)),
            new LifecycleStep('ww_contract_preparation', 'Contract Preparation', $S::SetupConfiguration, 'The well\'s contract is drawn up.',
                fn (ProjectFacts $f) => $f->contract ? StepStatus::Completed : null),

            // 6. Assignment & Resource Allocation
            new LifecycleStep('ww_partner_assignment', 'Partner / Implementer Assignment', $S::AssignmentResourceAllocation, 'A partner is assigned.',
                fn (ProjectFacts $f) => $f->project->implementer_id !== null ? StepStatus::Completed : null),
            new LifecycleStep('ww_execution_team', 'Execution Team Assignment', $S::AssignmentResourceAllocation, 'A project owner and an engineer are named on the project.',
                fn (ProjectFacts $f) => match (true) {
                    $f->project->project_owner_id !== null && $f->project->engineer_id !== null => StepStatus::Completed,
                    $f->project->project_owner_id !== null || $f->project->engineer_id !== null => StepStatus::InProgress,
                    default => null,
                }),
            new LifecycleStep('ww_engineering_resources', 'Engineering Resource Allocation', $S::AssignmentResourceAllocation, 'An engineer is named on the project.',
                fn (ProjectFacts $f) => $f->project->engineer_id !== null ? StepStatus::Completed : null),
            new LifecycleStep('ww_equipment', 'Equipment & Materials Allocation', $S::AssignmentResourceAllocation, 'Ticked by Operations.',
                manualBy: $ops, manualRole: 'Operations'),

            // 7. Funding & Readiness
            new LifecycleStep('ww_funding_confirmation', 'Funding Confirmation', $S::FundingReadiness, 'Funding reaches the execution threshold (70%). Followed, but it does not hold the well (5 November 2026).',
                fn (ProjectFacts $f) => match ($f->project->payment_status) {
                    PaymentStatus::ReadyForExecution, PaymentStatus::FullyFunded => StepStatus::Completed,
                    PaymentStatus::PartiallyFunded => StepStatus::InProgress,
                    default => null,
                }, tracking: true),
            new LifecycleStep('ww_budget_allocation', 'Budget Allocation', $S::FundingReadiness, 'Finance sets the approved budget.',
                fn (ProjectFacts $f) => $f->project->approved_budget !== null ? StepStatus::Completed : null),
            new LifecycleStep('ww_permit_confirmation', 'Permit Confirmation', $S::FundingReadiness, 'The Permits & Regulatory Approvals gate (stage 6) is approved.',
                self::stages(E::PermitsAndApprovals)),
            new LifecycleStep('ww_contract_readiness', 'Contract & Resource Readiness', $S::FundingReadiness, 'The partner accepts the contract.',
                fn (ProjectFacts $f) => match (true) {
                    $f->contractAccepted => StepStatus::Completed,
                    $f->contract => StepStatus::InProgress,
                    default => null,
                }),
            new LifecycleStep('ww_readiness_gate', 'Execution Readiness Gate', $S::FundingReadiness, 'Execution starts: the well moves to Drilling.',
                fn (ProjectFacts $f) => $f->stageOrder >= 4 ? StepStatus::Completed : null),

            // 8. Implementation / Delivery
            new LifecycleStep('ww_drilling_mobilization', 'Drilling Mobilization', $S::ImplementationDelivery, 'Work starts on engineering stage 8 (Drilling & Well Completion).',
                self::started(E::DrillingAndCompletion)),
            new LifecycleStep('ww_drilling_execution', 'Drilling Execution', $S::ImplementationDelivery, 'Engineering stage 8 (Drilling & Well Completion) is approved.',
                self::stages(E::DrillingAndCompletion)),
            new LifecycleStep('ww_well_testing', 'Well Testing', $S::ImplementationDelivery, 'The pumping test and water quality test (stages 9 and 10) are carried out and handed in.',
                self::handedIn(E::DevelopmentAndPumpingTest, E::WaterQualityTesting)),
            new LifecycleStep('ww_construction', 'Construction', $S::ImplementationDelivery, 'Stages 11 to 13 are approved: post-drilling review, final design, construction.',
                self::stages(E::PostDrillingReview, E::FinalSystemDesign, E::ConstructionAndInstallation)),
            new LifecycleStep('ww_commissioning', 'Commissioning', $S::ImplementationDelivery, 'Testing & Commissioning (stage 14) is carried out and handed in.',
                self::handedIn(E::TestingAndCommissioning)),

            // 9. Monitoring & Reporting (followed while the work goes on)
            new LifecycleStep('ww_field_monitoring', 'Field Monitoring', $S::MonitoringReporting, 'A field form is submitted.',
                fn (ProjectFacts $f) => $f->formSubmitted ? StepStatus::Completed : ($f->formDraft ? StepStatus::InProgress : null), tracking: true),
            new LifecycleStep('ww_progress_tracking', 'Project Progress Tracking', $S::MonitoringReporting, 'Runs during drilling and construction; complete at inauguration.',
                fn (ProjectFacts $f) => $f->stageOrder >= 6 ? StepStatus::Completed : ($f->stageOrder >= 4 ? StepStatus::InProgress : null), tracking: true),
            new LifecycleStep('ww_financial_tracking', 'Financial Tracking & Reporting', $S::MonitoringReporting, 'Payments are recorded; complete at the final reconciliation.',
                fn (ProjectFacts $f) => $f->reconciled ? StepStatus::Completed : ($f->anyPayment ? StepStatus::InProgress : null), tracking: true),
            new LifecycleStep('ww_impact_reporting', 'Donor & Impact Reporting', $S::MonitoringReporting, 'A report to the donor is sent.',
                fn (ProjectFacts $f) => $f->reportsSent !== [] ? StepStatus::Completed : ($f->reportDue ? StepStatus::InProgress : null), tracking: true),
            new LifecycleStep('ww_donor_communication', 'Donor Communication', $S::MonitoringReporting, 'Donor Care sends the Location Update email.',
                fn (ProjectFacts $f) => $f->locationEmailed() ? StepStatus::Completed : null, tracking: true),
            new LifecycleStep('ww_virtuous', 'Virtuous Integration', $S::MonitoringReporting, 'Phase two: updates to the CRM are not switched on yet.',
                fn () => StepStatus::NotApplicable, tracking: true),

            // 11. Completion Verification
            new LifecycleStep('ww_technical_completion', 'Technical Completion Verification', $S::CompletionVerification, 'Testing & Commissioning (stage 14) is approved.',
                self::stages(E::TestingAndCommissioning)),
            new LifecycleStep('ww_water_quality', 'Water Quality Testing', $S::CompletionVerification, 'The water quality results (stage 10) are approved.',
                self::stages(E::WaterQualityTesting)),
            new LifecycleStep('ww_pumping_tests', 'Pumping Tests', $S::CompletionVerification, 'The pumping test results (stage 9) are approved.',
                self::stages(E::DevelopmentAndPumpingTest)),
            new LifecycleStep('ww_technical_acceptance', 'Technical Acceptance', $S::CompletionVerification, 'Technical Acceptance (stage 15) is recorded.',
                self::stages(E::TechnicalAcceptance)),
            new LifecycleStep('ww_handover', 'Handover / Inauguration', $S::CompletionVerification, 'Handover (stage 16) is recorded and the well reaches Inauguration.',
                fn (ProjectFacts $f) => match (true) {
                    $f->stage(E::Handover) === PES::NOT_APPLICABLE && $f->stageOrder >= 6,
                    $f->stage(E::Handover) === PES::APPROVED && $f->stageOrder >= 6 => StepStatus::Completed,
                    $f->stage(E::Handover) === PES::APPROVED || $f->stageOrder >= 6 => StepStatus::InProgress,
                    default => null,
                }),

            // 12. Financial Reconciliation & Final Reporting
            new LifecycleStep('ww_final_reconciliation', 'Final Expenditure Reconciliation', $S::FinancialReconciliationFinalReporting, 'Finance prepares the final reconciliation and a second person approves it.',
                fn (ProjectFacts $f) => $f->reconciled ? StepStatus::Completed : ($f->reconciliationOpen ? StepStatus::InProgress : null)),
            new LifecycleStep('ww_outstanding_payments', 'Outstanding Payments Review', $S::FinancialReconciliationFinalReporting, 'Every installment of the contract is paid to the partner.',
                fn (ProjectFacts $f) => match (true) {
                    (float) $f->project->contracted_amount > 0 && $f->paidOut >= (float) $f->project->contracted_amount => StepStatus::Completed,
                    $f->paidOut > 0 => StepStatus::InProgress,
                    default => null,
                }),
            new LifecycleStep('ww_final_reporting', 'Final Project Reporting', $S::FinancialReconciliationFinalReporting, 'The final report is sent.',
                fn (ProjectFacts $f) => in_array(ProjectReport::FINAL, $f->reportsSent, true) ? StepStatus::Completed : null),
            new LifecycleStep('ww_donor_report', 'Donor Report Preparation', $S::FinancialReconciliationFinalReporting, 'Donor Care sends the completion email, or a donor impact report is sent.',
                fn (ProjectFacts $f) => $f->completionEmailed() || in_array(ProjectReport::DONOR_IMPACT, $f->reportsSent, true) ? StepStatus::Completed : null),

            // 13. Closure Review & Approval
            new LifecycleStep('ww_closure_review', 'Project Closure Review', $S::ClosureReviewApproval, 'Ticked by Operations.',
                manualBy: $ops, manualRole: 'Operations'),
            new LifecycleStep('ww_handover_documents', 'Handover Documentation Verification', $S::ClosureReviewApproval, 'A document is filed against the Handover stage.',
                fn (ProjectFacts $f) => ($f->stageDocuments[E::Handover->value] ?? false) ? StepStatus::Completed : null),
            new LifecycleStep('ww_financial_closure', 'Financial Closure Confirmation', $S::ClosureReviewApproval, 'The final reconciliation is recorded.',
                fn (ProjectFacts $f) => $f->reconciled ? StepStatus::Completed : null),
            new LifecycleStep('ww_closure_approval', 'Final Closure Approval', $S::ClosureReviewApproval, 'The project is closed.',
                fn (ProjectFacts $f) => $f->stageOrder >= 7 ? StepStatus::Completed : null),

            // 14. Records Retention & Access: archiving keeps them all at once.
            ...array_map(fn (array $s) => new LifecycleStep($s[0], $s[1], $S::RecordsRetentionAccess, 'The project is archived.',
                fn (ProjectFacts $f) => $f->project->archived_at !== null ? StepStatus::Completed : null), [
                    ['ww_archive_technical', 'Technical Documents Archiving'],
                    ['ww_archive_permits', 'Approvals & Permits Retention'],
                    ['ww_archive_financial', 'Financial Records Archiving'],
                    ['ww_archive_handover', 'Handover Evidence Retention'],
                    ['ww_archive_audit', 'Audit History Retention'],
                ]),

            // 15. Sustainability Follow-Up
            new LifecycleStep('ww_operational_follow_up', 'Operational Follow-up', $S::SustainabilityFollowUp, 'A post-handover visit is recorded.',
                self::followUp(fn ($v) => $v->visited_on !== null)),
            new LifecycleStep('ww_maintenance_owner', 'Maintenance Ownership Monitoring', $S::SustainabilityFollowUp, 'A maintenance contact is recorded on a follow-up.',
                self::followUp(fn ($v) => filled($v->maintenance_contact))),
            new LifecycleStep('ww_warranty', 'Warranty Monitoring', $S::SustainabilityFollowUp, 'A warranty date is recorded on a follow-up.',
                self::followUp(fn ($v) => $v->warranty_until !== null)),
            new LifecycleStep('ww_follow_up_report', 'Follow-up Visit / Report', $S::SustainabilityFollowUp, 'A follow-up report is linked.',
                self::followUp(fn ($v) => filled($v->report_link))),
            new LifecycleStep('ww_repair_tracking', 'Repair Action Tracking', $S::SustainabilityFollowUp, 'A repair action is recorded on a follow-up.',
                self::followUp(fn ($v) => filled($v->repair_action))),
        ];
    }

    /**
     * Completed when every listed engineering stage the well carries is
     * approved (or not applicable); Returned when one was rejected; In
     * Progress once work on any has started.
     */
    private static function stages(E ...$stages): Closure
    {
        return function (ProjectFacts $f) use ($stages): ?StepStatus {
            $statuses = array_values(array_filter(array_map(fn (E $s) => $f->stage($s), $stages), fn ($s) => $s !== null));

            if ($statuses === []) {
                return null;
            }

            if (array_diff($statuses, [PES::NOT_APPLICABLE]) === []) {
                return StepStatus::NotApplicable;
            }

            if (in_array(PES::REJECTED, $statuses, true)) {
                return StepStatus::Returned;
            }

            if (array_diff($statuses, [PES::APPROVED, PES::NOT_APPLICABLE]) === []) {
                return StepStatus::Completed;
            }

            return array_intersect($statuses, [PES::IN_PROGRESS, PES::SUBMITTED, PES::APPROVED]) !== [] ? StepStatus::InProgress : null;
        };
    }

    /** Completed once work on the stage has started at all. */
    private static function started(E $stage): Closure
    {
        return fn (ProjectFacts $f): ?StepStatus => match (true) {
            $f->stage($stage) === PES::NOT_APPLICABLE => StepStatus::NotApplicable,
            $f->stageStarted($stage) => StepStatus::Completed,
            default => null,
        };
    }

    /** Completed once the work is handed in (submitted or approved); Returned when rejected. */
    private static function handedIn(E ...$stages): Closure
    {
        return function (ProjectFacts $f) use ($stages): ?StepStatus {
            $statuses = array_values(array_filter(array_map(fn (E $s) => $f->stage($s), $stages), fn ($s) => $s !== null));

            return match (true) {
                $statuses === [] => null,
                array_diff($statuses, [PES::NOT_APPLICABLE]) === [] => StepStatus::NotApplicable,
                in_array(PES::REJECTED, $statuses, true) => StepStatus::Returned,
                array_diff($statuses, [PES::SUBMITTED, PES::APPROVED, PES::NOT_APPLICABLE]) === [] => StepStatus::Completed,
                in_array(PES::IN_PROGRESS, $statuses, true) || in_array(PES::SUBMITTED, $statuses, true) => StepStatus::InProgress,
                default => null,
            };
        };
    }

    /** Completed when a post-handover follow-up records it; In Progress while a visit is scheduled. */
    private static function followUp(Closure $recorded): Closure
    {
        return fn (ProjectFacts $f): ?StepStatus => match (true) {
            $f->followUps->contains($recorded) => StepStatus::Completed,
            $f->followUps->isNotEmpty() => StepStatus::InProgress,
            default => null,
        };
    }
}
