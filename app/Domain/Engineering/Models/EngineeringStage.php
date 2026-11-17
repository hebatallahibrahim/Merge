<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Models;

/**
 * The seventeen technical stages, in order.
 *
 * A fixed framework rather than a per-project template. Stages that do
 * not apply to a project are marked not applicable, which keeps the
 * reason visible instead of the stage silently absent.
 *
 * Project design was put in front of the engineering supplement's
 * sixteen at the client's request (5 November 2026): the design, the GPS
 * point and who the well serves come first.
 */
enum EngineeringStage: string
{
    case ProjectDesign = 'project_design';
    case FieldAssessment = 'field_assessment';
    case ExistingSourcesReview = 'existing_sources_review';
    case HydrogeologicalSurvey = 'hydrogeological_survey';
    case FeasibilityDecision = 'feasibility_decision';
    case PermitsAndApprovals = 'permits_and_approvals';
    case PreliminaryDesign = 'preliminary_design';
    case DrillingAndCompletion = 'drilling_and_completion';
    case DevelopmentAndPumpingTest = 'development_and_pumping_test';
    case WaterQualityTesting = 'water_quality_testing';
    case PostDrillingReview = 'post_drilling_review';
    case FinalSystemDesign = 'final_system_design';
    case ConstructionAndInstallation = 'construction_and_installation';
    case TestingAndCommissioning = 'testing_and_commissioning';
    case TechnicalAcceptance = 'technical_acceptance';
    case Handover = 'handover';
    case EngineeringClosure = 'engineering_closure';

    public function label(): string
    {
        return match ($this) {
            self::ProjectDesign => 'Project Design, GPS & Beneficiaries',
            self::FieldAssessment => 'Field & Needs Assessment',
            self::ExistingSourcesReview => 'Existing Water Sources Review',
            self::HydrogeologicalSurvey => 'Hydrogeological Assessment & Survey',
            self::FeasibilityDecision => 'Technical Feasibility Decision',
            self::PermitsAndApprovals => 'Permits & Regulatory Approvals',
            self::PreliminaryDesign => 'Preliminary Design & Drilling Specifications',
            self::DrillingAndCompletion => 'Drilling & Well Completion',
            self::DevelopmentAndPumpingTest => 'Well Development & Pumping Test',
            self::WaterQualityTesting => 'Water Quality Testing',
            self::PostDrillingReview => 'Post-Drilling Technical Review',
            self::FinalSystemDesign => 'Final System Design',
            self::ConstructionAndInstallation => 'Construction & Installation',
            self::TestingAndCommissioning => 'Testing & Commissioning',
            self::TechnicalAcceptance => 'Technical Acceptance',
            self::Handover => 'Handover',
            self::EngineeringClosure => 'Engineering Closure',
        };
    }

    public function sequence(): int
    {
        return array_search($this, self::cases(), true) + 1;
    }

    /** Last sequence whose gates must be signed off before drilling starts. */
    public static function gatesBeforeDrilling(): int
    {
        return self::DrillingAndCompletion->sequence() - 1;
    }

    /** Last sequence whose gates must be signed off before construction starts. */
    public static function gatesBeforeConstruction(): int
    {
        return self::PostDrillingReview->sequence();
    }

    /**
     * The points the system holds a project at until someone signs off.
     *
     * Three, not the five in the engineering supplement. Technical
     * acceptance and handover happen outside the system — the team
     * reviews and approves in the field — so the system records that
     * they happened rather than deciding whether they may.
     */
    public function isApprovalGate(): bool
    {
        return in_array($this, [
            self::FeasibilityDecision,
            self::PermitsAndApprovals,
            self::PostDrillingReview,
        ], true);
    }

    /**
     * Stages decided outside the system.
     *
     * Nothing is checked here. Someone marks that it happened, with a
     * date and who was involved. The only rule attached is that a
     * project cannot be closed while one of these is unrecorded — a
     * reminder that something was missed, not a judgement on whether it
     * was done properly.
     */
    public function isRecordedOutcome(): bool
    {
        return in_array($this, [
            self::TechnicalAcceptance,
            self::Handover,
        ], true);
    }

    /** Must be recorded before a project can be closed. */
    public function blocksClosure(): bool
    {
        return $this->isRecordedOutcome();
    }

    /**
     * Stages after which a project may be found unviable. The
     * feasibility decision can end a project before any money is spent
     * on drilling.
     */
    public function canRejectProject(): bool
    {
        return in_array($this, [
            self::FeasibilityDecision,
            self::PostDrillingReview,
        ], true);
    }
}
