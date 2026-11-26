<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\StageDeliverableDefinition;
use App\Domain\Engineering\Support\FieldFormCatalogue;
use Illuminate\Database\Seeder;

/**
 * The stage deliverables.
 *
 * Most rows are derived from what the engineering supplement says each
 * stage produces — not invented, but not confirmed either. Those are
 * flagged provisional so they show as such in the panel and get replaced
 * rather than quietly becoming the standard. The rows the client set on
 * 5 November 2026 (project design, the merged assessment form, test
 * results as documents, the contract, a photograph at every stage but
 * technical acceptance and handover) are not.
 *
 * Re-running after the real list arrives will not overwrite anything an
 * administrator has edited, because matching is on stage and name.
 */
class StageDeliverableSeeder extends Seeder
{
    /** [stage, name, type, minimum, required, provisional] */
    private const DELIVERABLES = [
        // The design, the GPS point and who the well serves.
        [EngineeringStage::ProjectDesign, 'Project design', 'document', 1, true, false],
        [EngineeringStage::ProjectDesign, 'GPS location', 'form', 1, true, false],
        [EngineeringStage::ProjectDesign, 'Beneficiaries', 'form', 1, true, false],
        [EngineeringStage::ProjectDesign, 'Project design photographs', 'photo', 1, true, false],

        // 3.1 — assess the site and confirm the need. Assessment and
        // beneficiaries are one form, at the client's request.
        [EngineeringStage::FieldAssessment, 'Site assessment and beneficiaries', 'form', 1, true, false],
        [EngineeringStage::FieldAssessment, 'Site photographs', 'photo', 4, true, true],

        // 3.2 — what is already there
        [EngineeringStage::ExistingSourcesReview, 'Existing water sources review', 'document', 1, true, true],
        [EngineeringStage::ExistingSourcesReview, 'Existing water sources photographs', 'photo', 1, true, false],

        // 3.3 — the survey that decides whether drilling is viable
        [EngineeringStage::HydrogeologicalSurvey, 'Hydrogeological survey report', 'document', 1, true, true],
        [EngineeringStage::HydrogeologicalSurvey, 'Recommended drilling location and target depth', 'form', 1, true, true],
        [EngineeringStage::HydrogeologicalSurvey, 'Survey photographs', 'photo', 1, true, false],

        // 3.4 — proceed, investigate further, relocate, or stop
        [EngineeringStage::FeasibilityDecision, 'Feasibility decision record', 'document', 1, true, true],
        [EngineeringStage::FeasibilityDecision, 'Feasibility photographs', 'photo', 1, true, false],

        // 3.5 — permissions before any drilling
        [EngineeringStage::PermitsAndApprovals, 'Government or local permit', 'document', 1, true, true],
        [EngineeringStage::PermitsAndApprovals, 'Permit photographs', 'photo', 1, true, false],

        // 3.6 — the design, adaptable to what is actually found
        [EngineeringStage::PreliminaryDesign, 'Preliminary well design', 'document', 1, true, true],
        [EngineeringStage::PreliminaryDesign, 'Drilling specifications', 'document', 1, true, true],
        [EngineeringStage::PreliminaryDesign, 'Design photographs', 'photo', 1, true, false],

        // 3.7 — what the ground actually turned out to be
        [EngineeringStage::DrillingAndCompletion, 'Drilling log', 'document', 1, true, true],
        [EngineeringStage::DrillingAndCompletion, 'Geological formations and water strikes', 'form', 1, true, true],
        [EngineeringStage::DrillingAndCompletion, 'Casing and screen record', 'document', 1, true, true],
        [EngineeringStage::DrillingAndCompletion, 'Drilling photographs', 'photo', 6, true, true],

        // 3.8 — does it actually yield water. Test results are handed in
        // as documents, at the client's request.
        [EngineeringStage::DevelopmentAndPumpingTest, 'Pumping test results', 'document', 1, true, false],
        [EngineeringStage::DevelopmentAndPumpingTest, 'Yield and water level record', 'document', 1, true, false],
        [EngineeringStage::DevelopmentAndPumpingTest, 'Well development photographs', 'photo', 1, true, false],

        // 3.9 — is the water usable
        [EngineeringStage::WaterQualityTesting, 'Water quality analysis certificate', 'document', 1, true, false],
        [EngineeringStage::WaterQualityTesting, 'Water sampling photographs', 'photo', 1, true, false],

        // 3.10 — is the well acceptable to build on
        [EngineeringStage::PostDrillingReview, 'Post-drilling technical review', 'document', 1, true, true],
        [EngineeringStage::PostDrillingReview, 'Post-drilling review photographs', 'photo', 1, true, false],

        // 3.11 — design the rest around the real well data
        [EngineeringStage::FinalSystemDesign, 'Final system design', 'document', 1, true, true],
        [EngineeringStage::FinalSystemDesign, 'Component specifications', 'document', 1, true, true],
        [EngineeringStage::FinalSystemDesign, 'Final design photographs', 'photo', 1, true, false],

        // 3.12 — build it, under the signed contract
        [EngineeringStage::ConstructionAndInstallation, 'Contract', 'document', 1, true, false],
        [EngineeringStage::ConstructionAndInstallation, 'Installation record', 'document', 1, true, true],
        [EngineeringStage::ConstructionAndInstallation, 'Construction photographs', 'photo', 6, true, true],

        // 3.13 — does the finished system work
        [EngineeringStage::TestingAndCommissioning, 'Commissioning report', 'document', 1, true, true],
        [EngineeringStage::TestingAndCommissioning, 'Performance verification', 'document', 1, true, false],
        [EngineeringStage::TestingAndCommissioning, 'Commissioning photographs', 'photo', 1, true, false],

        // 3.14 — final technical sign-off. Signed on site, so no photographs.
        [EngineeringStage::TechnicalAcceptance, 'Technical acceptance certificate', 'document', 1, true, true],
        [EngineeringStage::TechnicalAcceptance, 'Outstanding observations closed', 'form', 1, true, true],

        // 3.15 — hand it to whoever will run it: the document alone.
        [EngineeringStage::Handover, 'Handover certificate', 'document', 1, true, true],

        // 3.16 — close it, with the donor-facing evidence in place
        [EngineeringStage::EngineeringClosure, 'Complete technical documentation pack', 'document', 1, true, true],
        // Required by the partner agreements: branded signage, and
        // high-quality media for every donor-sponsored well.
        [EngineeringStage::EngineeringClosure, 'Plaque and branded signage photograph', 'photo', 2, true, true],
        [EngineeringStage::EngineeringClosure, 'Completion media', 'video', 1, false, true],
    ];

    public function run(): void
    {
        foreach (self::DELIVERABLES as [$stage, $name, $type, $minimum, $required, $provisional]) {
            StageDeliverableDefinition::firstOrCreate([
                'stage' => $stage->value,
                'name' => $name,
                'well_type_id' => null,
            ], [
                'type' => $type,
                'minimum_count' => $minimum,
                'is_required' => $required,
                'is_provisional' => $provisional,
                'description' => $provisional
                    ? 'Provisional. Derived from the engineering supplement; awaiting confirmation from Engineering.'
                    : 'Set by the client, 5 November 2026.',
            ]);
        }

        // Each "form" item is handed in by filling its form in on screen.
        foreach (FieldFormCatalogue::EVIDENCE_FORMS as $name => $code) {
            StageDeliverableDefinition::where('type', 'form')
                ->where('name', $name)
                ->whereNull('form_code')
                ->update(['form_code' => $code]);
        }
    }
}
