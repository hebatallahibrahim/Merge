<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Engineering\Models\EngineeringStage;
use App\Domain\Engineering\Models\WellTypeStage;
use App\Domain\Project\Models\WellType;
use Illuminate\Database\Seeder;

/**
 * The type-by-stage matrix, from the client's own workflow sheet.
 *
 * Three well classes by depth:
 *   shallow        10–20 m
 *   semi-artesian  up to 60 m
 *   artesian       over 60 m
 *
 * Blank cells in the sheet are treated as optional, not excluded — the
 * client confirmed a shallow well may still be tested, it simply is not
 * obliged to be.
 */
class WellTypeStageSeeder extends Seeder
{
    private const R = WellTypeStage::REQUIRED;

    private const O = WellTypeStage::OPTIONAL;

    /**
     * [stage, shallow, semi-artesian, artesian]
     */
    private const MATRIX = [
        // Put in front of the sheet's stages by the client, 5 November 2026.
        [EngineeringStage::ProjectDesign,            self::R, self::R, self::R],
        [EngineeringStage::FieldAssessment,          self::R, self::R, self::R],
        [EngineeringStage::ExistingSourcesReview,    self::O, self::R, self::R],

        // The sheet gives hydrogeological study to the deeper classes only.
        [EngineeringStage::HydrogeologicalSurvey,    self::O, self::R, self::R],
        [EngineeringStage::FeasibilityDecision,      self::O, self::R, self::R],

        [EngineeringStage::PermitsAndApprovals,      self::R, self::R, self::R],
        [EngineeringStage::PreliminaryDesign,        self::O, self::R, self::R],
        [EngineeringStage::DrillingAndCompletion,    self::R, self::R, self::R],

        // No pumping test on a shallow well. The artesian class adds
        // chemical analysis on top.
        [EngineeringStage::DevelopmentAndPumpingTest, self::O, self::R, self::R],

        // Water quality is tested on every class, per Sheet2.
        [EngineeringStage::WaterQualityTesting,      self::R, self::R, self::R],

        [EngineeringStage::PostDrillingReview,       self::O, self::R, self::R],
        [EngineeringStage::FinalSystemDesign,        self::O, self::R, self::R],
        [EngineeringStage::ConstructionAndInstallation, self::R, self::R, self::R],
        [EngineeringStage::TestingAndCommissioning,  self::O, self::R, self::R],

        // Decided outside the system, but recorded on every class.
        [EngineeringStage::TechnicalAcceptance,      self::R, self::R, self::R],
        [EngineeringStage::Handover,                 self::R, self::R, self::R],
        [EngineeringStage::EngineeringClosure,       self::R, self::R, self::R],
    ];

    /** Slugs grouped by depth class. */
    private const CLASSES = [
        0 => ['shallow-hand-pump', 'shallow-electric', 'shallow-solar', 'electric-pump-well', 'solar-well'],
        1 => ['artesian-hand-pump', 'deep-water-well'],
        2 => ['artesian-solar', 'artesian-electric', 'borehole-well', 'custom-well'],
    ];

    public function run(): void
    {
        foreach (self::CLASSES as $column => $slugs) {
            $typeIds = WellType::whereIn('slug', $slugs)->pluck('id', 'slug');

            foreach ($typeIds as $typeId) {
                foreach (self::MATRIX as $row) {
                    /** @var EngineeringStage $stage */
                    $stage = $row[0];

                    WellTypeStage::updateOrCreate([
                        'well_type_id' => $typeId,
                        'stage' => $stage->value,
                    ], [
                        'requirement' => $row[$column + 1],
                        'note' => 'From the client workflow sheet, 27 August 2026.',
                    ]);
                }
            }
        }
    }
}
