<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The client's changes to the stage list (5 November 2026).
 *
 * - A new first stage, project design: the design, the GPS point and the
 *   beneficiaries. Every other stage moves down one place.
 * - Site assessment and beneficiaries become one form.
 * - Test results are handed in as documents; there is no separate kind.
 * - Construction asks for the contract.
 * - Every stage asks for at least one photograph, except technical
 *   acceptance (signed off on site) and handover (the certificate only).
 * - Handover asks for the handover document alone.
 *
 * Only the general list is changed. A template with its own list for a
 * stage keeps it, since someone chose those items on purpose.
 *
 * The new items are asked of new projects only, the client decided. A
 * project already under way gets them as optional, so an approval that
 * was ready yesterday is not held up today by a photograph nobody asked
 * for when the work was done. Its project design stage is optional too.
 */
return new class extends Migration
{
    private const NEW_STAGE = 'project_design';

    private const NOTE = 'Set by the client, 5 November 2026.';

    /** @var list<int> Items this migration added, made optional on existing projects. */
    private array $added = [];

    /** Photograph items added where a stage has none, named for the stage. */
    private const PHOTOS = [
        'project_design' => 'Project design photographs',
        'existing_sources_review' => 'Existing water sources photographs',
        'hydrogeological_survey' => 'Survey photographs',
        'feasibility_decision' => 'Feasibility photographs',
        'permits_and_approvals' => 'Permit photographs',
        'preliminary_design' => 'Design photographs',
        'development_and_pumping_test' => 'Well development photographs',
        'water_quality_testing' => 'Water sampling photographs',
        'post_drilling_review' => 'Post-drilling review photographs',
        'final_system_design' => 'Final design photographs',
        'testing_and_commissioning' => 'Commissioning photographs',
    ];

    public function up(): void
    {
        DB::transaction(function () {
            $this->addStageToTemplates();
            $this->addStageToWellTypes();
            $this->addStageToProjects();

            // A fresh install gets the new list from StageDeliverableSeeder.
            if (DB::table('stage_deliverable_definitions')->exists()) {
                $this->reworkDeliverables();
                $this->optionalOnExistingProjects();
            }
        });
    }

    public function down(): void
    {
        // Merged items and moved evidence cannot be split back apart, so
        // this is undone by restoring the backup taken before deploying.
    }

    private function addStageToTemplates(): void
    {
        foreach (DB::table('engineering_templates')->get() as $template) {
            $stages = DB::table('engineering_template_stages')->where('engineering_template_id', $template->id);

            if ((clone $stages)->where('stage', self::NEW_STAGE)->exists()) {
                continue;
            }

            (clone $stages)->increment('sequence');

            DB::table('engineering_template_stages')->insert([
                'engineering_template_id' => $template->id,
                'stage' => self::NEW_STAGE,
                'sequence' => 1,
                'requirement' => 'required',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // The two the client picks from carry their stage count in the name.
        $renames = [
            'Full well (all 16 stages)' => 'Full well (all 17 stages)',
            'Small well (4 stages)' => 'Small well (5 stages)',
        ];

        foreach ($renames as $from => $to) {
            if (! DB::table('engineering_templates')->where('name', $to)->exists()) {
                DB::table('engineering_templates')->where('name', $from)->update(['name' => $to, 'updated_at' => now()]);
            }
        }

        DB::table('engineering_templates')
            ->where('name', 'Small well (5 stages)')
            ->where('description', 'Assessment, drilling, water test and handover only.')
            ->update(['description' => 'Project design, assessment, drilling, water test and handover only.']);
    }

    private function addStageToWellTypes(): void
    {
        $typeIds = DB::table('well_type_stages')->distinct()->pluck('well_type_id');

        foreach ($typeIds as $typeId) {
            DB::table('well_type_stages')->insertOrIgnore([
                'well_type_id' => $typeId,
                'stage' => self::NEW_STAGE,
                'requirement' => 'required',
                'note' => self::NOTE,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Open projects get the stage to do; finished ones get it marked not
     * applicable, since it did not exist when they were built.
     */
    private function addStageToProjects(): void
    {
        $projects = DB::table('projects')
            ->whereIn('id', DB::table('project_engineering_stages')->select('project_id'))
            ->whereNotIn('id', DB::table('project_engineering_stages')->where('stage', self::NEW_STAGE)->select('project_id'))
            ->get(['id', 'status', 'engineering_template_id']);

        foreach ($projects as $project) {
            $finished = in_array($project->status, ['closed', 'cancelled'], true);

            DB::table('project_engineering_stages')->where('project_id', $project->id)->increment('sequence');

            DB::table('project_engineering_stages')->insert([
                'project_id' => $project->id,
                'stage' => self::NEW_STAGE,
                'sequence' => 1,
                'status' => $finished ? 'not_applicable' : 'pending',
                'is_approval_gate' => false,
                'is_recorded_outcome' => false,
                'requirement' => $finished ? 'not_applicable' : 'optional',
                'engineering_template_id' => $project->engineering_template_id,
                'note' => $finished ? 'Added after this project had finished.' : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function reworkDeliverables(): void
    {
        // No separate kind for test results any more, wherever they are.
        DB::table('stage_deliverable_definitions')->where('type', 'test_result')
            ->update(['type' => 'document', 'updated_at' => now()]);

        $this->add('project_design', 'Project design', 'document');
        $this->add('project_design', 'GPS location', 'form');
        $this->add('project_design', 'Beneficiaries', 'form');

        // Site assessment and beneficiaries are one form; evidence already
        // handed in for either is kept against it.
        $merged = $this->general('field_assessment', 'Site assessment report')->value('id');
        $beneficiaries = $this->general('field_assessment', 'Beneficiary count and intended use')->value('id');

        if ($merged !== null) {
            DB::table('stage_deliverable_definitions')->where('id', $merged)
                ->update($this->confirmed(['name' => 'Site assessment and beneficiaries', 'type' => 'form']));
        }

        if ($merged !== null && $beneficiaries !== null) {
            $this->moveEvidence($beneficiaries, $merged);
            DB::table('stage_deliverable_definitions')->where('id', $beneficiaries)->delete();
        }

        $this->general('development_and_pumping_test', 'Yield and water level record')
            ->update($this->confirmed(['type' => 'document']));

        $this->add('construction_and_installation', 'Contract', 'document');

        // Handover is the handover document alone. Details already handed
        // in stay on record, no longer asked for.
        $details = $this->general('handover', 'Receiving entity details');

        if ($details->exists()) {
            $id = (clone $details)->value('id');
            DB::table('stage_deliverable_submissions')->where('definition_id', $id)->exists()
                ? (clone $details)->update($this->confirmed(['is_required' => false]))
                : (clone $details)->delete();
        }

        foreach (self::PHOTOS as $stage => $name) {
            $hasPhoto = DB::table('stage_deliverable_definitions')
                ->whereNull('engineering_template_stage_id')
                ->whereNull('well_type_id')
                ->where('stage', $stage)
                ->where('type', 'photo')
                ->exists();

            if (! $hasPhoto) {
                $this->add($stage, $name, 'photo');
            }
        }
    }

    /** An item on the general list (every project, every well type). */
    private function general(string $stage, string $name): Builder
    {
        return DB::table('stage_deliverable_definitions')
            ->whereNull('engineering_template_stage_id')
            ->whereNull('well_type_id')
            ->where('stage', $stage)
            ->where('name', $name);
    }

    private function add(string $stage, string $name, string $type): void
    {
        if ($this->general($stage, $name)->exists()) {
            return;
        }

        $this->added[] = DB::table('stage_deliverable_definitions')->insertGetId([
            'stage' => $stage,
            'well_type_id' => null,
            'name' => $name,
            'type' => $type,
            'minimum_count' => 1,
            'is_required' => true,
            'is_provisional' => false,
            'description' => self::NOTE,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Every project there is now, including the project design stage just
     * added to it, gets each new item as optional, through the same
     * per-project choice the Engineering tab sets. Projects created after
     * this are asked for them.
     */
    private function optionalOnExistingProjects(): void
    {
        foreach (DB::table('stage_deliverable_definitions')->whereIn('id', $this->added)->get(['id', 'stage']) as $definition) {
            DB::table('project_engineering_stages')
                ->where('stage', $definition->stage)
                ->orderBy('id')
                ->select('id')
                ->chunk(500, function ($stages) use ($definition) {
                    DB::table('stage_item_overrides')->insertOrIgnore($stages->map(fn ($s) => [
                        'project_engineering_stage_id' => $s->id,
                        'definition_id' => $definition->id,
                        'is_required' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ])->all());
                });
        }
    }

    /** @param  array<string, mixed>  $changes */
    private function confirmed(array $changes): array
    {
        return [...$changes, 'is_provisional' => false, 'description' => self::NOTE, 'updated_at' => now()];
    }

    /**
     * Re-points evidence from one item to another. A project's required or
     * optional choice on the removed item is dropped, not moved: making
     * the beneficiaries optional must not make the whole assessment so.
     */
    private function moveEvidence(int $from, int $to): void
    {
        DB::table('stage_deliverable_submissions')->where('definition_id', $from)->update(['definition_id' => $to]);
        DB::table('stage_item_overrides')->where('definition_id', $from)->delete();
    }
};
