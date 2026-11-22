<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Engineering templates: which of the sixteen stages a kind of well goes
 * through, and what each stage asks for.
 *
 * The client wants a large borehole to run all sixteen stages and a small
 * well perhaps four, picked as easily as choosing a template. Until now
 * that lived in a seeded type-by-stage table nobody could edit. It
 * becomes templates the team can edit, one set as the default for each
 * well type, and a project can switch template while its stages are
 * still untouched.
 *
 * Stages are still all created for every project; a stage a template
 * leaves out is marked not applicable, so the decision stays on record.
 */
return new class extends Migration
{
    private const SMALL_WELL = [
        'field_assessment' => 'required',
        'drilling_and_completion' => 'required',
        'water_quality_testing' => 'required',
        'handover' => 'required',
    ];

    /** Shallow types in the client's workflow sheet (10–20 m). */
    private const SHALLOW = ['shallow-hand-pump', 'shallow-electric', 'shallow-solar'];

    public function up(): void
    {
        Schema::create('engineering_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('engineering_template_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('engineering_template_id')->constrained()->cascadeOnDelete();
            $table->string('stage');
            $table->unsignedTinyInteger('sequence');

            // required · optional · not_applicable
            $table->string('requirement')->default('required');
            $table->timestamps();

            $table->unique(['engineering_template_id', 'stage'], 'eng_template_stage_unique');
        });

        Schema::table('well_types', function (Blueprint $table) {
            $table->foreignId('engineering_template_id')->nullable()
                ->constrained()->nullOnDelete();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('engineering_template_id')->nullable()
                ->constrained()->nullOnDelete();
        });

        // Which template each stage of a project follows. Kept per stage so
        // a stage with work on it keeps the list it started with when the
        // project switches template.
        Schema::table('project_engineering_stages', function (Blueprint $table) {
            $table->foreignId('engineering_template_id')->nullable()
                ->constrained()->nullOnDelete();
        });

        // A template's own list of what a stage asks for. When a stage's
        // template has items for it, those replace the general list. The
        // constraint is named: the default name is over MySQL's 64 limit.
        Schema::table('stage_deliverable_definitions', function (Blueprint $table) {
            $table->foreignId('engineering_template_stage_id')->nullable()
                ->constrained(indexName: 'sdd_template_stage_id_foreign')->cascadeOnDelete();
        });

        $this->seedTemplates();
    }

    public function down(): void
    {
        Schema::table('stage_deliverable_definitions', function (Blueprint $table) {
            $table->dropForeign('sdd_template_stage_id_foreign');
            $table->dropColumn('engineering_template_stage_id');
        });
        Schema::table('project_engineering_stages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('engineering_template_id');
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('engineering_template_id');
        });
        Schema::table('well_types', function (Blueprint $table) {
            $table->dropConstrainedForeignId('engineering_template_id');
        });
        Schema::dropIfExists('engineering_template_stages');
        Schema::dropIfExists('engineering_templates');
    }

    /**
     * The two the client described (everything, and a small well), then
     * one template per other distinct column of the existing matrix. Each
     * well type gets the template matching its column as its default, so
     * new projects start exactly as they did before.
     */
    private function seedTemplates(): void
    {
        $stages = $this->stageOrder();
        $everything = array_fill_keys($stages, 'required');

        $full = $this->createTemplate(
            'Full well (all 16 stages)',
            'Every stage required. For deep wells, boreholes and artesian wells.',
            $everything,
        );

        $this->createTemplate(
            'Small well (4 stages)',
            'Assessment, drilling, water test and handover only.',
            array_merge(array_fill_keys($stages, 'not_applicable'), self::SMALL_WELL),
        );

        $byType = DB::table('well_type_stages')->get()->groupBy('well_type_id');
        $types = DB::table('well_types')->whereIn('id', $byType->keys())->get()->keyBy('id');

        // Well types grouped by identical columns.
        $groups = [];
        foreach ($byType as $typeId => $rows) {
            $matrix = [];
            foreach ($stages as $stage) {
                $matrix[$stage] = $rows->firstWhere('stage', $stage)?->requirement ?? 'required';
            }

            $groups[md5(json_encode($matrix))]['matrix'] = $matrix;
            $groups[md5(json_encode($matrix))]['types'][] = $types[$typeId] ?? null;
        }

        foreach ($groups as $group) {
            $groupTypes = array_filter($group['types']);
            $slugs = array_map(fn ($t) => $t->slug, $groupTypes);

            $templateId = match (true) {
                $group['matrix'] === $everything => $full,
                array_intersect($slugs, self::SHALLOW) !== [] => $this->createTemplate(
                    // Two shallow groups with different columns cannot share a name.
                    DB::table('engineering_templates')->where('name', 'Shallow well (10–20 m)')->exists()
                        ? 'Shallow well (10–20 m), '.reset($groupTypes)->name
                        : 'Shallow well (10–20 m)',
                    'From the client workflow sheet (27 August 2026): the core stages required, the studies optional.',
                    $group['matrix'],
                ),
                default => $this->createTemplate(
                    (reset($groupTypes)->name ?? 'Well').' (standard)',
                    'From the client workflow sheet (27 August 2026).',
                    $group['matrix'],
                ),
            };

            DB::table('well_types')->whereIn('id', array_map(fn ($t) => $t->id, $groupTypes))
                ->update(['engineering_template_id' => $templateId]);
        }
    }

    /** @param  array<string, string>  $matrix  stage => requirement */
    private function createTemplate(string $name, string $description, array $matrix): int
    {
        $id = DB::table('engineering_templates')->insertGetId([
            'name' => $name,
            'description' => $description,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sequence = 0;
        foreach ($matrix as $stage => $requirement) {
            DB::table('engineering_template_stages')->insert([
                'engineering_template_id' => $id,
                'stage' => $stage,
                'sequence' => ++$sequence,
                'requirement' => $requirement,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $id;
    }

    /**
     * The stage values in order, written out: a migration must not change
     * meaning if the enum later does.
     *
     * @return array<int, string>
     */
    private function stageOrder(): array
    {
        return [
            'field_assessment', 'existing_sources_review', 'hydrogeological_survey',
            'feasibility_decision', 'permits_and_approvals', 'preliminary_design',
            'drilling_and_completion', 'development_and_pumping_test', 'water_quality_testing',
            'post_drilling_review', 'final_system_design', 'construction_and_installation',
            'testing_and_commissioning', 'technical_acceptance', 'handover', 'engineering_closure',
        ];
    }
};
