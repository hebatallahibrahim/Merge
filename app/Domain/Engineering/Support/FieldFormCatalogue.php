<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Support;

use App\Domain\Engineering\Models\EngineeringStage;

/**
 * The client's eighteen engineering field forms, E01 to E18 ("Well
 * Engineering Field Forms", Revision 03, received 19 November 2026),
 * held as data so one screen can draw any of them and one table can
 * store what was filled in.
 *
 * Each form keeps the sheet's own sections, labels, units and choice
 * lists. Section A of every sheet (project, record, country, site) is
 * not repeated here: the project already knows it, so only the well or
 * asset ID and the district are asked for. The signatures block becomes
 * who saved the record and who checked it.
 *
 * Field keys are what is stored. Change a label freely; change a key and
 * records already saved lose that answer.
 */
final class FieldFormCatalogue
{
    /** The revision of the client's workbook these definitions follow. */
    public const REVISION = '03';

    /** Signed by "Checked by" on the sheet: anyone who works the checklist. */
    public const SIGNER_CHECKER = 'checker';

    /** Signed by "Approving engineer" on the sheet: Engineering only. */
    public const SIGNER_ENGINEER = 'engineer';

    /**
     * Evidence items of type "form" and the on-screen form that hands each
     * one in. E02, E05 and E15 are the client's sheets; P01 to P03 cover
     * the three items the workbook has no sheet for.
     */
    public const EVIDENCE_FORMS = [
        'GPS location' => 'P01',
        'Beneficiaries' => 'P02',
        'Site assessment and beneficiaries' => 'P03',
        'Recommended drilling location and target depth' => 'E02',
        'Geological formations and water strikes' => 'E05',
        'Outstanding observations closed' => 'E15',
    ];

    private const SECTIONS_OF_WELL = ['Blank casing', 'Screen', 'Open hole', 'Conductor', 'Other'];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $forms = null;

    /** @return array<string, array<string, mixed>> keyed by code, in the sheet's order */
    public static function all(): array
    {
        return self::$forms ??= collect(self::definitions())->keyBy('code')->all();
    }

    /** @return array<string, mixed>|null */
    public static function find(?string $code): ?array
    {
        return self::all()[$code] ?? null;
    }

    /** @return array<string, array<string, mixed>> the forms filled in at one stage */
    public static function forStage(EngineeringStage $stage): array
    {
        return array_filter(self::all(), fn (array $form): bool => $form['stage'] === $stage);
    }

    /** @return array<string, string> "E05" => "E05 · Drilling execution record" */
    public static function options(): array
    {
        return array_map(fn (array $form): string => self::name($form), self::all());
    }

    /** @param array<string, mixed> $form */
    public static function name(array $form): string
    {
        return "{$form['code']} · {$form['title']}";
    }

    /**
     * Every field of a form in one list, tables included, for checking
     * and tidying what comes back from the screen.
     *
     * @param  array<string, mixed>  $form
     * @return list<array<string, mixed>>
     */
    public static function fields(array $form): array
    {
        return array_merge(...array_map(fn (array $section): array => $section['fields'], $form['sections']));
    }

    /** @return list<array<string, mixed>> */
    private static function definitions(): array
    {
        return [
            // P01 to P03 are not in the client's workbook: three evidence
            // items are of type "form" but had no sheet, so a short form of
            // our own stands in until the client sends theirs.
            self::form('P01', 'GPS location', 'Project set-up', EngineeringStage::ProjectDesign,
                'One reading per record, taken at the proposed well point.', 'Field officer or partner', [
                    self::section('Location', [
                        self::num('latitude', 'Latitude (WGS 84)'),
                        self::num('longitude', 'Longitude (WGS 84)'),
                        self::num('accuracy', 'GPS accuracy (m)'),
                        self::pick('method', 'How it was taken', ['Phone GPS', 'Handheld GPS', 'Survey instrument', 'Read from a map']),
                        self::date('reading_date', 'Date taken'),
                        self::text('landmark', 'Village / nearest landmark'),
                        self::area('directions', 'Directions to the site'),
                    ]),
                ]),

            self::form('P02', 'Beneficiaries', 'Project set-up', EngineeringStage::ProjectDesign,
                'The community the well will serve.', 'Field officer or partner', [
                    self::section('Who the well serves', [
                        self::text('community', 'Community / village'),
                        self::num('people', 'People served'),
                        self::num('households', 'Households'),
                        self::num('children', 'Children under 18'),
                        self::text('institutions', 'Schools, clinics or mosques served'),
                        self::pick('basis', 'Where the figures come from', ['Headcount', 'Household survey', 'Community leader estimate', 'Local authority record', 'Other']),
                        self::area('notes', 'Notes'),
                    ]),
                ]),

            self::form('P03', 'Site assessment and beneficiaries', 'Project set-up', EngineeringStage::FieldAssessment,
                'One site visit per record.', 'Field assessor', [
                    self::section('Site visit', [
                        self::date('visit_date', 'Visit date'),
                        self::text('community', 'Community / village'),
                        self::num('latitude', 'Latitude (WGS 84)'),
                        self::num('longitude', 'Longitude (WGS 84)'),
                        self::pick('current_source', 'Current water source', ['Borehole', 'Dug well', 'Spring', 'River or pond', 'Water vendor', 'Rainwater', 'None']),
                        self::num('distance_km', 'Distance to current water (km)'),
                        self::pick('access', 'Site access', ['Year-round', 'Dry season only', 'Difficult', 'Not accessible']),
                        self::pick('land', 'Land', ['Community land', 'Private land, consent given', 'Government land', 'Not confirmed']),
                    ]),
                    self::section('Beneficiaries', [
                        self::num('people', 'People served'),
                        self::num('households', 'Households'),
                        self::text('vulnerable', 'Vulnerable groups (elderly, disabled, orphans)'),
                    ]),
                    self::section('Findings', [
                        self::area('need', 'Need observed'),
                        self::pick('recommendation', 'Recommendation', ['Proceed', 'Proceed with conditions', 'Do not proceed', 'Investigate further']),
                        self::area('conditions', 'Conditions or follow-up'),
                    ]),
                ]),

            self::form('E01', 'Existing water sources review', 'Pre-drilling', EngineeringStage::ExistingSourcesReview,
                'One source or survey area per record.', 'Field assessor', [
                    self::section('Source and service', [
                        self::text('source_name', 'Source name, ID or survey area'),
                        self::date('visit_date', 'Visit date'),
                        self::pick('source_type', 'Source type', ['Drilled borehole', 'Dug well', 'Spring', 'Piped supply', 'Surface water', 'Other', 'None found']),
                        self::pick('condition', 'Condition', ['Working', 'Partly working', 'Not working', 'Unknown', 'No source found']),
                        self::text('use_population', 'Use and population served'),
                        self::pick('dry_season', 'Dry-season availability', ['Reliable', 'Limited', 'Unavailable', 'Unknown', 'Not applicable']),
                        self::text('owner_operator', 'Existing owner / operator'),
                        self::text('restriction', 'Access or use restriction'),
                        self::text('evidence_ref', 'Evidence ref. (photo / record)'),
                        self::area('key_gap', 'Key gap or observed issue'),
                    ]),
                    self::section('Source measurements (if required for reuse)', [
                        self::num('discharge', 'Available discharge (m³/h)'),
                        self::pick('basis', 'Basis', ['Measured', 'Verified record', 'Reported estimate', 'Unknown']),
                        self::text('test_ref', 'Measurement / test ref.'),
                        self::area('limits', 'Known yield, reliability or quality limits. Link latest valid test if available.'),
                    ]),
                    self::section('Field recommendation', [
                        self::pick('action', 'Action', ['New borehole', 'Equip existing source', 'Rehabilitate source', 'Investigate further', 'No work required']),
                        self::area('reason', 'Reason / verification still needed'),
                    ]),
                ]),

            self::form('E02', 'Recommended drilling location and target depth', 'Pre-drilling', EngineeringStage::HydrogeologicalSurvey,
                'One recommended point per record. Reference the signed survey report.', 'Hydrogeologist / field engineer', [
                    self::section('Survey recommendation', [
                        self::text('report_ref', 'Report ref. and revision'),
                        self::text('surveyor', 'Surveyor / firm'),
                        self::text('point_id', 'Point ID / map or line reference'),
                        self::pick('priority', 'Priority', ['Primary', 'Alternative']),
                        self::num('target_depth', 'Target depth below ground (m)'),
                        self::text('depth_range', 'Survey depth range (m), if stated'),
                        self::num('latitude', 'Latitude (WGS 84)'),
                        self::num('longitude', 'Longitude (WGS 84)'),
                        self::date('peg_date', 'Field peg date'),
                        self::area('constraint', 'Site or sanitary constraint from the survey. Record the action needed, if any.'),
                    ]),
                    self::section('Additional survey data (if applicable)', [
                        self::text('grid_ref', 'Grid reference + CRS (if supplied)'),
                        self::text('formation', 'Expected formation / aquifer, if identified'),
                        self::text('elevation', 'Ground elevation (m) and datum'),
                    ]),
                    self::section('Field verification', [
                        self::pick('verified', 'Point verified on site?', ['Yes', 'No', 'Pending']),
                        self::text('verifier_ref', 'Verifier / map or site photo ref.'),
                        self::pick('disposition', 'Point disposition', ['Recommended', 'Hold for verification', 'Alternative only']),
                    ]),
                ]),

            self::form('E03', 'Permits and site readiness', 'Pre-drilling', EngineeringStage::PermitsAndApprovals,
                'Complete applicable clearances before mobilisation.', 'Site supervisor', [
                    self::section('Site access and readiness', [
                        self::pick('access', 'Access and working area', ['Ready', 'Restricted', 'Pending']),
                        self::date('check_date', 'Site check date'),
                        self::text('landowner', 'Landowner / authorizing organization'),
                        self::area('site_control', 'Access, public safety, buried or overhead service conflicts, and site control actions'),
                    ]),
                    self::section('Permit and consent register', [
                        self::table('permits', [
                            self::text('type', 'Permit / consent type'),
                            self::text('authority', 'Authority'),
                            self::text('ref', 'Ref. or applicability reason'),
                            self::text('dates', 'Issued / expiry date'),
                            self::pick('status', 'Status', ['Pending', 'Obtained', 'Not applicable', 'Expired']),
                        ]),
                    ]),
                    self::section('Pre-start decision', [
                        self::pick('readiness', 'Site readiness', ['Ready', 'Ready with conditions', 'Hold']),
                        self::text('open_action', 'Open action / owner / due date'),
                        self::area('outstanding', 'Outstanding condition or supporting clearance reference'),
                    ]),
                ]),

            self::form('E04', 'Preliminary design and drilling specifications', 'Pre-drilling', EngineeringStage::PreliminaryDesign,
                'Use the authorised design revision and drilling limits.', 'Design / supervising engineer', [
                    self::section('Work basis and drilling limits', [
                        self::pick('scope', 'Scope', ['New well plus equipping', 'Drilling only', 'Existing well equipping', 'Rehabilitation']),
                        self::text('point_ref', 'Well point / existing asset ref.'),
                        self::text('spec_revision', 'Approved drawing / BoQ / spec revision'),
                        self::text('demand', 'Intended water use and demand (m³/day)'),
                        self::num('depth_target', 'Depth target below ground (m)'),
                        self::num('review_depth', 'Review depth below ground (m), if specified'),
                        self::num('max_depth', 'Maximum authorized depth (m)'),
                        self::text('method', 'Planned method / hole size by interval'),
                        self::text('release_ref', 'Engineer / release ref.'),
                        self::area('hold_points', 'Hold points, early stop or deepening instructions. State who can approve a change.'),
                    ]),
                    self::section('Planned well construction (if in scope)', [
                        self::table('construction', [
                            self::pick('section', 'Section', self::SECTIONS_OF_WELL),
                            self::num('from', 'From (m)'),
                            self::num('to', 'To (m)'),
                            self::num('od', 'OD (mm)'),
                            self::text('material', 'Material / wall class'),
                            self::text('slot', 'Slot (mm), if used'),
                        ]),
                        self::text('gravel', 'Gravel grading and placement'),
                        self::text('grout', 'Grout / sanitary seal and headworks'),
                    ]),
                    self::section('Inspection and test plan', [
                        self::area('test_plan', 'Development, verticality checks and pumping or quality tests required by specification. Cite criteria instead of copying them.'),
                    ]),
                ], signer: self::SIGNER_ENGINEER),

            self::form('E05', 'Drilling execution record', 'Drilling and testing', EngineeringStage::DrillingAndCompletion,
                'One shift per record. Assign a new attempt ID to a replacement hole.', 'Drilling supervisor', [
                    self::section('Shift and depth', [
                        self::date('shift_date', 'Shift date'),
                        self::text('shift_window', 'Shift / time window'),
                        self::text('rig', 'Rig ID / contractor'),
                        self::text('plan_ref', 'Drill plan ref. (E04)'),
                        self::num('approved_target', 'Approved target (m)'),
                        self::text('point_id', 'Approved point ID (E02)'),
                        self::num('start_depth', 'Start depth (m below ground)'),
                        self::num('end_depth', 'End depth (m below ground)'),
                        self::num('metres', 'Metres drilled in shift'),
                        self::num('latitude', 'As-drilled latitude (WGS 84)'),
                        self::num('longitude', 'As-drilled longitude (WGS 84)'),
                        self::text('relocation_ref', 'Point verification / relocation ref.'),
                    ], 'Record as-drilled coordinates once per attempt, and again only if the point is corrected. Use E18 for a relocation.'),
                    self::section('Drilling and formation log', [
                        self::table('log', [
                            self::num('from', 'From (m)'),
                            self::num('to', 'To (m)'),
                            self::text('formation', 'Formation / sample ref.'),
                            self::text('method', 'Method / bit'),
                            self::num('hole_dia', 'Hole Ø (mm)'),
                            self::text('penetration', 'Penetration rate or losses'),
                        ]),
                    ]),
                    self::section('Water strikes', [
                        self::table('strikes', [
                            self::num('depth', 'Strike depth (m)'),
                            self::num('flow', 'Observed flow (m³/h)'),
                            self::pick('basis', 'Reading basis', ['Measured', 'Estimated', 'Not measured']),
                            self::text('observations', 'Method / observations'),
                        ]),
                    ]),
                    self::section('End of shift or attempt', [
                        self::pick('outcome', 'Outcome', ['In progress', 'At planned depth', 'Stopped shallow', 'Deepened', 'Dry', 'Low yield', 'Abandoned', 'On hold']),
                        self::text('log_ref', 'Daily log or sample ref.'),
                        self::text('deviation_ref', 'E18 deviation / failure ref.'),
                        self::area('downtime', 'Downtime, remedial action or instructions for next shift'),
                    ]),
                ], asset: 'Well / attempt ID'),

            self::form('E06', 'Borehole completion and development', 'Drilling and testing', EngineeringStage::DrillingAndCompletion,
                'Record actual installed construction and the completion drawing reference.', 'Drilling supervisor', [
                    self::section('Completion and development', [
                        self::num('final_depth', 'Final depth below ground (m)'),
                        self::date('completion_date', 'Completion date'),
                        self::text('drawing_ref', 'As-built completion drawing / log ref.'),
                        self::text('datum', 'Depth datum for installed intervals'),
                        self::text('headworks', 'Headworks / cap and sanitary protection'),
                        self::pick('development_status', 'Development status', ['Complete', 'Repeat required', 'Pending', 'Out of scope']),
                        self::text('development_method', 'Development method / date'),
                        self::num('development_time', 'Total development time (h)'),
                        self::text('turbidity', 'Final sand / turbidity result and unit'),
                        self::num('accessible_depth', 'Final accessible depth (m)'),
                        self::num('measuring_point', 'Measuring point above ground (m)'),
                        self::text('inspection_ref', 'Completion inspection reference'),
                    ]),
                    self::section('Installed well construction', [
                        self::table('construction', [
                            self::pick('section', 'Section', self::SECTIONS_OF_WELL),
                            self::num('from', 'From (m)'),
                            self::num('to', 'To (m)'),
                            self::num('od', 'OD (mm)'),
                            self::text('material', 'Material / wall class'),
                            self::text('slot', 'Slot (mm)'),
                        ]),
                        self::table('annular', [
                            self::pick('item', 'Annular item', ['Gravel pack', 'Grout', 'Sanitary seal', 'Backfill', 'Other']),
                            self::num('from', 'From (m)'),
                            self::num('to', 'To (m)'),
                            self::text('material', 'Material and grading'),
                        ]),
                    ]),
                    self::section('Completion inspection', [
                        self::text('verticality_ref', 'Verticality / plumbness evidence ref.'),
                        self::pick('centralisers', 'Centralisers and bottom cap verified?', ['Yes', 'No', 'Not applicable']),
                        self::text('disinfection_ref', 'Disinfection record ref.'),
                    ]),
                    self::section('Completion outcome', [
                        self::pick('outcome', 'Completion outcome', ['Ready for test', 'Hold', 'Failed', 'Out of scope']),
                        self::text('exception_ref', 'Exception or corrective action ref. (E18)'),
                    ]),
                ], asset: 'Well / attempt ID'),

            self::form('E07', 'Pumping and recovery test summary', 'Drilling and testing', EngineeringStage::DevelopmentAndPumpingTest,
                'One test event per record. Attach the pumping and recovery time series.', 'Test lead / hydrogeologist', [
                    self::section('Test setup', [
                        self::datetime('test_start', 'Test start'),
                        self::datetime('test_end', 'Test end'),
                        self::text('report_ref', 'Test report and raw readings ref.'),
                        self::text('datum', 'Water level datum / reference point'),
                        self::text('flow_method', 'Flow measurement method'),
                        self::num('pump_setting', 'Test pump setting (m below datum)'),
                        self::num('static_level', 'Pre-test static level (m below datum)'),
                        self::pick('condition', 'Test condition', ['New borehole', 'Existing borehole', 'Retest']),
                        self::text('plan_ref', 'Test plan / previous result ref.'),
                    ]),
                    self::section('Step-drawdown test (if specified)', [
                        self::table('steps', [
                            self::text('step', 'Step no.'),
                            self::num('duration', 'Duration (min)'),
                            self::num('discharge', 'Discharge (m³/h)'),
                            self::num('end_level', 'End level (m below datum)'),
                            self::text('observation', 'Observation / interruption'),
                        ]),
                    ]),
                    self::section('Constant-rate pumping and recovery', [
                        self::num('discharge', 'Actual test discharge (m³/h)'),
                        self::num('duration', 'Pumping duration (h)'),
                        self::num('end_level', 'End pumping level (m below datum)'),
                        self::num('drawdown', 'End drawdown (m)'),
                        self::num('recovery_time', 'Recovery monitoring (min)'),
                        self::num('recovery_level', 'Last recovery level (m below datum)'),
                    ], 'Use a single datum for all levels. Where levels cannot be measured, leave them blank and state the reason.'),
                    self::section('Test interpretation', [
                        self::num('abstraction', 'Recommended abstraction (m³/h)'),
                        self::pick('outcome', 'Outcome', ['Valid for review', 'Inconclusive', 'Retest required', 'On hold']),
                        self::text('review_ref', 'Reviewed report / repeat test ref.'),
                        self::area('limits', 'Discharge variation, interruptions or operating limits from the signed interpretation'),
                    ]),
                ]),

            self::form('E08', 'Water quality result summary', 'Drilling and testing', EngineeringStage::WaterQualityTesting,
                'One sample per record. Reference the signed laboratory report.', 'Water-quality focal point', [
                    self::section('Sample and report', [
                        self::text('sample_id', 'Sample ID'),
                        self::datetime('collected', 'Collected date and time'),
                        self::text('sampling_point', 'Sampling point / raw or treated'),
                        self::text('lab_ref', 'Laboratory and report ref.'),
                        self::text('intended_use', 'Intended use'),
                        self::text('criterion', 'Criterion / authority and version'),
                        self::text('custody_ref', 'Sample condition / custody ref., if required'),
                        self::text('previous_ref', 'Previous sample or retest ref., if applicable'),
                    ]),
                    self::section('Water quality results', [
                        self::table('results', [
                            self::text('parameter', 'Parameter'),
                            self::text('result', 'Result incl. qualifier'),
                            self::text('unit', 'Unit'),
                            self::text('limit', 'Applicable limit / criterion'),
                            self::pick('finding', 'Finding', ['Within criterion', 'Outside criterion', 'Pending', 'Not assessed']),
                        ]),
                    ]),
                    self::section('Suitability decision for stated use', [
                        self::pick('outcome', 'Outcome', ['Pending', 'Suitable', 'Suitable with conditions', 'Unsuitable', 'Further test required']),
                        self::text('action_owner', 'Resampling or action owner / due date'),
                        self::area('restrictions', 'Restrictions, treatment or retest instruction. Specify affected uses.'),
                    ]),
                ]),

            self::form('E09', 'Post-drilling design and release for equipping', 'Drilling and testing', EngineeringStage::PostDrillingReview,
                'Use reviewed completion and test results for equipment selection.', 'Design engineer', [
                    self::section('Design input and required duty', [
                        self::text('completion_ref', 'Well completion ref. (E06)'),
                        self::text('pumping_ref', 'Pumping review ref. (E07)'),
                        self::text('quality_ref', 'Water quality decision ref. (E08)'),
                        self::num('abstraction_limit', 'Approved abstraction limit (m³/h)'),
                        self::num('design_discharge', 'Design discharge (m³/h)'),
                        self::num('tdh', 'Design total dynamic head (m)'),
                        self::text('pump_setting', 'Proposed pump setting (m below stated datum)'),
                        self::text('datum', 'Datum / design water level'),
                        self::text('calc_ref', 'Design calculation / pump curve ref.'),
                        self::num('demand', 'Design demand (m³/day)'),
                        self::num('run_time', 'Planned run time (h/day)'),
                        self::text('daily_limit', 'Daily abstraction limit / basis'),
                    ]),
                    self::section('Equipment schedule (applicable items)', [
                        self::table('equipment', [
                            self::pick('component', 'Component', ['Pump', 'Drive', 'Solar', 'Grid backup', 'Tank', 'Tower', 'Network', 'Booster', 'Other']),
                            self::text('duty', 'Proposed duty / specification'),
                            self::text('power', 'Power / capacity'),
                            self::text('source_ref', 'Source / design ref.'),
                        ]),
                        self::area('limits', 'Hydraulic limits / protection requirements / design revision'),
                    ]),
                    self::section('Release recommendation', [
                        self::pick('action', 'Action', ['Release to equipping', 'Retest', 'Revise design', 'Alternative source', 'Drilling-only acceptance', 'Hold']),
                        self::text('released_scope', 'Released scope / drawing and BoQ ref.'),
                    ]),
                ], signer: self::SIGNER_ENGINEER),

            self::form('E10', 'Civil works inspection', 'Construction and installation', EngineeringStage::ConstructionAndInstallation,
                'One inspection lot per record. Identify the applicable hold point.', 'Site inspector', [
                    self::section('Inspection lot', [
                        self::text('item', 'Item or chainage'),
                        self::date('inspection_date', 'Inspection date'),
                        self::text('spec_revision', 'Drawing / specification revision'),
                        self::pick('work_type', 'Work type', ['Wellhead', 'Apron', 'Kiosk', 'Foundation', 'Tower', 'Fence', 'Trench', 'Other']),
                        self::pick('timing', 'Timing', ['Before covering', 'During work', 'Final check', 'Reinspection']),
                        self::text('crew', 'Contractor or work crew'),
                    ], 'Enter only applicable checks, such as trench depth and bedding, reinforcement and anchors, concrete tests, or protective finishes.'),
                    self::section('Checks and actual measurements', [
                        self::table('checks', [
                            self::text('check', 'Check item / location'),
                            self::text('specified', 'Specified value / ref.'),
                            self::text('actual', 'Actual value and unit'),
                            self::pick('outcome', 'Outcome', ['Pass', 'Hold', 'Fail', 'Not applicable']),
                            self::text('evidence', 'Evidence ref.'),
                        ]),
                    ]),
                    self::section('Inspection finding', [
                        self::pick('outcome', 'Outcome', ['Released', 'Released with listed items', 'Hold', 'Fail', 'Not applicable']),
                        self::text('corrective_ref', 'Corrective action or reinspection ref.'),
                        self::area('affected', 'Affected area, action owner and reinspection date if required'),
                    ]),
                ]),

            self::form('E11', 'Pump and power installation', 'Construction and installation', EngineeringStage::ConstructionAndInstallation,
                'Record installed equipment. Mark checks outside scope N/A.', 'Mechanical / electrical supervisor', [
                    self::section('Pump installation', [
                        self::date('installation_date', 'Installation date'),
                        self::text('schedule_ref', 'Approved equipment schedule / E09 ref.'),
                        self::text('pump', 'Pump make, model and serial'),
                        self::pick('supply', 'Supply source', ['Solar', 'Grid', 'Generator', 'Hybrid', 'Manual', 'Other']),
                        self::num('motor_rating', 'Motor rating (kW)'),
                        self::text('rated_duty', 'Rated duty (m³/h at m TDH)'),
                        self::num('approved_depth', 'Approved setting depth (m)'),
                        self::num('installed_depth', 'Installed depth (m), same datum'),
                        self::text('submergence', 'Datum / verified actual submergence basis'),
                        self::text('rising_main', 'Rising main size and pressure class'),
                        self::text('cable', 'Cable size, length and joint ref.'),
                        self::text('support_ref', 'Support / check valve / clamp inspection ref.'),
                    ]),
                    self::section('Power and controls (powered systems)', [
                        self::table('controls', [
                            self::text('item', 'Item / check'),
                            self::text('model', 'Model / serial or check ID'),
                            self::text('actual', 'Actual configuration / rating / reading'),
                            self::pick('result', 'Result', ['Pass', 'Hold', 'Fail', 'N/A']),
                            self::text('evidence', 'Evidence / action ref.'),
                        ], rows: ['PV array / string layout', 'Drive / controller', 'Backup supply / changeover', 'Earthing / bonding', 'Isolation / surge protection', 'Dry-run / pressure protection', 'Cable / joint test']),
                        self::text('diagrams_ref', 'PV string schedule / single-line diagram / electrical test report ref.'),
                    ]),
                    self::section('Installation readiness', [
                        self::pick('outcome', 'Outcome', ['Ready for commissioning', 'Checks pending', 'Hold', 'Not applicable']),
                        self::text('evidence_ref', 'Installation evidence / corrective action ref.'),
                    ]),
                ]),

            self::form('E12', 'Tank, support and distribution installation', 'Construction and installation', EngineeringStage::ConstructionAndInstallation,
                'Record tanks and network segments against the as-built drawing.', 'Site supervisor', [
                    self::section('Asset and as-built reference', [
                        self::date('installation_date', 'Installation date'),
                        self::text('asbuilt_ref', 'As-built drawing / survey ref.'),
                        self::text('design_revision', 'Approved design revision'),
                    ]),
                    self::section('Storage assets (if in scope)', [
                        self::table('tanks', [
                            self::text('tank', 'Tank ID / location'),
                            self::pick('scope', 'Scope', ['New', 'Existing connection', 'Rehabilitation']),
                            self::num('volume', 'Volume (m³)'),
                            self::num('height', 'Support height (m)'),
                            self::text('check_ref', 'Tank inlet / overflow / isolation check ref.'),
                        ]),
                    ]),
                    self::section('Distribution segments (if in scope)', [
                        self::table('segments', [
                            self::text('segment', 'Segment / start and end point'),
                            self::text('material', 'Material and OD (mm)'),
                            self::text('pressure_class', 'Pressure class'),
                            self::num('length', 'Length (m)'),
                            self::text('elevation_ref', 'Installation or inlet elevation ref.'),
                            self::text('valve_ref', 'Valve / outlet and as-built ref.'),
                        ]),
                        self::area('route_ref', 'Route / valve / outlet IDs per as-built drawing. Profile and hydraulic review ref. for gravity or booster works.'),
                    ]),
                    self::section('Installation outcome', [
                        self::pick('status', 'Status', ['In progress', 'Ready for testing', 'On hold']),
                        self::text('deviation_ref', 'Trench inspection, tie-in or deviation ref.'),
                    ]),
                ]),

            self::form('E13', 'Construction progress and readiness', 'Construction and installation', EngineeringStage::ConstructionAndInstallation,
                'One reporting period per record. Reference measured quantities.', 'Site supervisor', [
                    self::section('Reporting period', [
                        self::date('start_date', 'Start date'),
                        self::date('end_date', 'End date'),
                        self::text('programme_ref', 'Work programme / current BoQ ref.'),
                    ]),
                    self::section('Measured progress', [
                        self::table('progress', [
                            self::text('package', 'Package / item ID'),
                            self::text('unit', 'Unit'),
                            self::num('approved_qty', 'Approved qty.'),
                            self::num('this_period', 'This period'),
                            self::num('to_date', 'To date'),
                            self::pick('status', 'Status', ['Not started', 'In progress', 'Complete', 'On hold']),
                            self::text('evidence', 'Evidence ref.'),
                        ]),
                    ]),
                    self::section('Work ready for the next step', [
                        self::pick('action', 'Recommended action', ['Continue work', 'Release applicable package for testing', 'Hold']),
                        self::text('package_state', 'Package ready or blocked'),
                        self::text('next_inspection', 'Next inspection / target date'),
                        self::area('blockers', 'Blockers, hold-point refs. and next field action with owner'),
                    ]),
                ]),

            self::form('E14', 'Commissioning and functional tests', 'Commissioning and acceptance', EngineeringStage::TestingAndCommissioning,
                'Use the approved test conditions and acceptance criteria.', 'Commissioning lead', [
                    self::section('Test setup', [
                        self::date('test_date', 'Test date'),
                        self::text('boundary', 'Asset or test boundary'),
                        self::text('procedure_ref', 'Approved procedure / criteria ref.'),
                        self::text('organisation', 'Testing organization / witness'),
                        self::text('instrument_ref', 'Instrument / calibration ref.'),
                        self::text('record_ref', 'Test record ref.'),
                    ], 'Use N/A for out-of-scope tests. Record operating conditions and measured results or the detailed test sheet reference.'),
                    self::section('Readings and observations', [
                        self::table('readings', [
                            self::text('test', 'Test / operating condition'),
                            self::text('required', 'Required value / reference'),
                            self::text('actual', 'Actual result'),
                            self::text('unit', 'Unit'),
                            self::pick('result', 'Result', ['Pass', 'Hold', 'Fail', 'N/A']),
                            self::text('ref', 'Detailed test / action ref.'),
                        ], rows: ['Pump flow / head', 'Start / stop controls', 'Dry-run / level protection', 'Supply isolation / changeover', 'Earthing / electrical checks', 'Tank filling / overflow', 'Network pressure / leakage', 'Remote outlet flow / pressure', 'Flushing / disinfection', 'Water quality suitability']),
                    ]),
                    self::section('Functional outcome', [
                        self::pick('outcome', 'Overall outcome', ['Pass', 'Hold', 'Fail']),
                        self::text('quality_ref', 'Water quality or clearance ref. (E08)'),
                        self::text('exception_ref', 'Engineering exception ref. (E18)'),
                        self::area('restrictions', 'Unreleased systems, operating restrictions or retest instruction'),
                    ]),
                ]),

            self::form('E15', 'Technical acceptance record', 'Commissioning and acceptance', EngineeringStage::TechnicalAcceptance,
                'Identify the accepted scope and any unresolved items or exclusions.', 'Authorised engineering reviewer', [
                    self::section('Evidence reviewed', [
                        self::date('inspection_date', 'Inspection date'),
                        self::text('scope', 'Scope / asset IDs verified'),
                        self::text('asbuilt_ref', 'Design revision and as-built record ref.'),
                        self::text('linked_tests', 'Linked tests (E07 / E08 / E14, as applicable)'),
                        self::text('defect_ref', 'Nonconformity or defect register ref.'),
                    ]),
                    self::section('Open items and exclusions', [
                        self::table('open_items', [
                            self::text('issue', 'Issue / item ref.'),
                            self::pick('priority', 'Priority', ['Minor', 'Major', 'Critical']),
                            self::text('disposition', 'Disposition / action'),
                            self::text('responsible', 'Responsible party'),
                            self::date('due', 'Due date'),
                        ]),
                    ]),
                    self::section('Engineering decision', [
                        self::pick('decision', 'Decision', ['Accepted', 'Accepted with listed minor items', 'Returned for correction', 'Rejected']),
                        self::date('decision_date', 'Decision date'),
                        self::text('document_ref', 'Acceptance document ref.'),
                        self::area('scope_limits', 'Accepted scope, held scope and limitations'),
                    ]),
                ], signer: self::SIGNER_ENGINEER),

            self::form('E16', 'Handover record', 'Handover', EngineeringStage::Handover,
                'Record accepted assets and items actually transferred.', 'Site engineer and receiving operator', [
                    self::section('Transfer of assets', [
                        self::date('handover_date', 'Handover date'),
                        self::text('asset_scope', 'Accepted asset scope / register ref.'),
                        self::text('acceptance_ref', 'Technical acceptance ref. (E15)'),
                        self::text('delivering', 'Delivering organisation'),
                        self::text('receiving', 'Receiving organisation'),
                        self::text('receiver', 'Receiver name / role'),
                        self::text('operator', 'Operator / maintenance lead'),
                        self::text('service_contact', 'Service contact / escalation route'),
                        self::text('training', 'Training date / attendance record'),
                    ]),
                    self::section('Handover checklist', [
                        self::table('checklist', [
                            self::text('item', 'Item'),
                            self::text('ref', 'Ref. or revision'),
                            self::pick('delivered', 'Delivered?', ['Yes', 'No', 'Not applicable']),
                            self::text('recipient', 'Recipient / expiry or action date'),
                        ], rows: ['As-built / asset register', 'Operation and maintenance instructions', 'Test reports / acceptance', 'Warranties / service contacts', 'Keys / tools / spares (if in scope)']),
                    ]),
                    self::section('Signed transfer', [
                        self::text('certificate_ref', 'Certificate ref.'),
                        self::text('receiver_signature', 'Receiver signature / date'),
                        self::text('warranty', 'Warranty start / latest expiry if applicable'),
                        self::area('restrictions', 'Operating restrictions / residual action, owner and due date'),
                    ]),
                ]),

            // E17 and E18 belong to no single stage: a review can sit at any
            // of the three review points, and a change can arise anywhere.
            self::form('E17', 'Engineering review and release', 'Engineering reviews and changes', null,
                'Reference the submitted records and revision under review.', 'Authorised reviewer', [
                    self::section('Work under review', [
                        self::pick('review_point', 'Review point', ['Pre-works', 'Post-drilling or existing well', 'Technical acceptance']),
                        self::date('submission_date', 'Submission date'),
                        self::text('submitted_by', 'Submitted by / organization'),
                        self::text('scope', 'Scope / asset references'),
                        self::text('form_ref', 'Applicable form and revision'),
                        self::text('basis_ref', 'Spec / design basis ref.'),
                    ]),
                    self::section('Evidence reviewed', [
                        self::table('evidence', [
                            self::text('document', 'Document / record'),
                            self::text('revision', 'Revision or date'),
                            self::pick('finding', 'Finding', ['Accepted', 'Returned', 'Pending', 'Not applicable']),
                            self::text('comments', 'Hold point / comments'),
                        ]),
                    ]),
                    self::section('Engineering decision', [
                        self::pick('decision', 'Decision', ['Approved', 'Returned', 'On hold', 'Rejected', 'Not applicable']),
                        self::date('decision_date', 'Decision date'),
                        self::text('decision_ref', 'Decision reference'),
                        self::area('released', 'Scope released, hold condition or applicability reason'),
                        self::area('next_action', 'Next action, owner and deadline'),
                    ]),
                ], signer: self::SIGNER_ENGINEER),

            self::form('E18', 'Engineering change or corrective action', 'Engineering reviews and changes', null,
                'Reference the approved baseline and record the authorised disposition.', 'Field lead and approving engineer', [
                    self::section('Finding and proposed action', [
                        self::text('issue_ref', 'Issue ref. / date raised'),
                        self::text('affected', 'Affected asset / attempt'),
                        self::text('baseline_ref', 'Approved baseline ref.'),
                        self::pick('event_type', 'Event type', ['Site change', 'Early stop', 'Deepening', 'Dry well', 'Low yield', 'Re-drill', 'Retest', 'Design change', 'Defect', 'Other']),
                        self::text('raised_by', 'Raised by'),
                        self::text('evidence_ref', 'Evidence ref.'),
                        self::area('condition', 'Observed condition and proposed action'),
                    ]),
                    self::section('Change impact (if applicable)', [
                        self::text('baseline', 'Approved baseline / proposed depth or quantity'),
                        self::text('net_change', 'Net change (+/- and unit)'),
                        self::text('impact', 'Time / cost impact or related ref.'),
                    ]),
                    self::section('Decision and closure', [
                        self::pick('status', 'Decision / status', ['Open', 'Awaiting approval', 'Work authorised', 'Correction in progress', 'Ready for verification', 'Closed', 'Rejected']),
                        self::text('approval_ref', 'Approval ref. / date'),
                        self::text('owner', 'Work owner and target closure'),
                        self::area('limits', 'Approval limits / previous and replacement attempt or point IDs'),
                        self::area('closure', 'Verified correction / retest record, verifier and actual closure date'),
                    ]),
                ]),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return array<string, mixed>
     */
    private static function form(
        string $code,
        string $title,
        string $group,
        ?EngineeringStage $stage,
        string $note,
        string $completedBy,
        array $sections,
        string $signer = self::SIGNER_CHECKER,
        string $asset = 'Well / asset ID',
    ): array {
        return [
            'code' => $code,
            'title' => $title,
            'group' => $group,
            'stage' => $stage,
            'note' => $note,
            'completed_by' => $completedBy,
            'signer' => $signer,
            'asset_label' => $asset,
            'sections' => $sections,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private static function section(string $title, array $fields, ?string $hint = null): array
    {
        return ['title' => $title, 'hint' => $hint, 'fields' => $fields];
    }

    /** @return array<string, mixed> */
    private static function text(string $key, string $label): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'text'];
    }

    /** @return array<string, mixed> */
    private static function area(string $key, string $label): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'area'];
    }

    /** @return array<string, mixed> */
    private static function num(string $key, string $label): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'num'];
    }

    /** @return array<string, mixed> */
    private static function date(string $key, string $label): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'date'];
    }

    /** @return array<string, mixed> */
    private static function datetime(string $key, string $label): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'datetime'];
    }

    /**
     * @param  list<string>  $options
     * @return array<string, mixed>
     */
    private static function pick(string $key, string $label, array $options): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'pick', 'options' => $options];
    }

    /**
     * A log on the sheet: rows are added as needed. With `rows`, the sheet
     * prints the first column itself (E11's checks, E14's tests, E16's
     * checklist), so those rows are fixed and only the rest is filled in.
     *
     * @param  list<array<string, mixed>>  $columns
     * @param  list<string>|null  $rows
     * @return array<string, mixed>
     */
    private static function table(string $key, array $columns, ?array $rows = null): array
    {
        return ['key' => $key, 'label' => null, 'type' => 'table', 'columns' => $columns, 'rows' => $rows];
    }
}
