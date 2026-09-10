<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use Illuminate\Database\Seeder;

/**
 * A provisional set of stage deliverables.
 *
 * Every row is derived from what the engineering supplement says each
 * stage produces — not invented, but not confirmed either. All are
 * flagged provisional so they show as such in the panel and get replaced
 * rather than quietly becoming the standard.
 *
 * Re-running after the real list arrives will not overwrite anything an
 * administrator has edited, because matching is on stage and name.
 */
class StageDeliverableSeeder extends Seeder
{
    /** [stage, name, type, minimum, required] */
    private const DELIVERABLES = [
        // 3.1 — assess the site and confirm the need
        [EngineeringStage::FieldAssessment, 'Site assessment report', 'document', 1, true],
        [EngineeringStage::FieldAssessment, 'Site photographs', 'photo', 4, true],
        [EngineeringStage::FieldAssessment, 'Beneficiary count and intended use', 'form', 1, true],

        // 3.2 — what is already there
        [EngineeringStage::ExistingSourcesReview, 'Existing water sources review', 'document', 1, true],

        // 3.3 — the survey that decides whether drilling is viable
        [EngineeringStage::HydrogeologicalSurvey, 'Hydrogeological survey report', 'document', 1, true],
        [EngineeringStage::HydrogeologicalSurvey, 'Recommended drilling location and target depth', 'form', 1, true],

        // 3.4 — proceed, investigate further, relocate, or stop
        [EngineeringStage::FeasibilityDecision, 'Feasibility decision record', 'document', 1, true],

        // 3.5 — permissions before any drilling
        [EngineeringStage::PermitsAndApprovals, 'Government or local permit', 'document', 1, true],

        // 3.6 — the design, adaptable to what is actually found
        [EngineeringStage::PreliminaryDesign, 'Preliminary well design', 'document', 1, true],
        [EngineeringStage::PreliminaryDesign, 'Drilling specifications', 'document', 1, true],

        // 3.7 — what the ground actually turned out to be
        [EngineeringStage::DrillingAndCompletion, 'Drilling log', 'document', 1, true],
        [EngineeringStage::DrillingAndCompletion, 'Geological formations and water strikes', 'form', 1, true],
        [EngineeringStage::DrillingAndCompletion, 'Casing and screen record', 'document', 1, true],
        [EngineeringStage::DrillingAndCompletion, 'Drilling photographs', 'photo', 6, true],

        // 3.8 — does it actually yield water
        [EngineeringStage::DevelopmentAndPumpingTest, 'Pumping test results', 'test_result', 1, true],
        [EngineeringStage::DevelopmentAndPumpingTest, 'Yield and water level record', 'form', 1, true],

        // 3.9 — is the water usable
        [EngineeringStage::WaterQualityTesting, 'Water quality analysis certificate', 'test_result', 1, true],

        // 3.10 — is the well acceptable to build on
        [EngineeringStage::PostDrillingReview, 'Post-drilling technical review', 'document', 1, true],

        // 3.11 — design the rest around the real well data
        [EngineeringStage::FinalSystemDesign, 'Final system design', 'document', 1, true],
        [EngineeringStage::FinalSystemDesign, 'Component specifications', 'document', 1, true],

        // 3.12 — build it
        [EngineeringStage::ConstructionAndInstallation, 'Installation record', 'document', 1, true],
        [EngineeringStage::ConstructionAndInstallation, 'Construction photographs', 'photo', 6, true],

        // 3.13 — does the finished system work
        [EngineeringStage::TestingAndCommissioning, 'Commissioning report', 'document', 1, true],
        [EngineeringStage::TestingAndCommissioning, 'Performance verification', 'test_result', 1, true],

        // 3.14 — final technical sign-off
        [EngineeringStage::TechnicalAcceptance, 'Technical acceptance certificate', 'document', 1, true],
        [EngineeringStage::TechnicalAcceptance, 'Outstanding observations closed', 'form', 1, true],

        // 3.15 — hand it to whoever will run it
        [EngineeringStage::Handover, 'Handover certificate', 'document', 1, true],
        [EngineeringStage::Handover, 'Receiving entity details', 'form', 1, true],

        // 3.16 — close it, with the donor-facing evidence in place
        [EngineeringStage::EngineeringClosure, 'Complete technical documentation pack', 'document', 1, true],
        // Required by the partner agreements: branded signage, and
        // high-quality media for every donor-sponsored well.
        [EngineeringStage::EngineeringClosure, 'Plaque and branded signage photograph', 'photo', 2, true],
        [EngineeringStage::EngineeringClosure, 'Completion media', 'video', 1, false],
    ];

    public function run(): void
    {
        foreach (self::DELIVERABLES as [$stage, $name, $type, $minimum, $required]) {
            StageDeliverableDefinition::firstOrCreate([
                'stage' => $stage->value,
                'name' => $name,
                'well_type_id' => null,
            ], [
                'type' => $type,
                'minimum_count' => $minimum,
                'is_required' => $required,
                'is_provisional' => true,
                'description' => 'Provisional. Derived from the engineering supplement; awaiting confirmation from Engineering.',
            ]);
        }
    }
}
