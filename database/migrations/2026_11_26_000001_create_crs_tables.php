<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The CRS (Baitulmaal programmes) tables, built from the CRS production
 * schema of 25 November 2026 plus its two later migrations (comment likes,
 * user avatars), instead of replaying the CRS's 83 migrations.
 *
 * Only the two tables whose names clash with the wells module are renamed:
 * projects -> crs_projects and users -> crs_users. The rest keep their CRS
 * names. Tenancy is gone (the client runs Baitulmaal only), so the tenants
 * and domains tables are not created and tenant_id is a plain, inert column.
 *
 * Roles, permissions and the activity log are platform tables, so they keep
 * the package defaults and can serve both modules once the users merge.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tableNames = config('permission.table_names');

        Schema::create($tableNames['permissions'], function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });

        Schema::create($tableNames['roles'], function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });

        Schema::create($tableNames['model_has_permissions'], function (Blueprint $table) use ($tableNames): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type'], 'model_has_permissions_model_id_model_type_index');
            $table->foreign('permission_id')->references('id')->on($tableNames['permissions'])->cascadeOnDelete();
            $table->primary(['permission_id', 'model_id', 'model_type'], 'model_has_permissions_permission_model_type_primary');
        });

        Schema::create($tableNames['model_has_roles'], function (Blueprint $table) use ($tableNames): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type'], 'model_has_roles_model_id_model_type_index');
            $table->foreign('role_id')->references('id')->on($tableNames['roles'])->cascadeOnDelete();
            $table->primary(['role_id', 'model_id', 'model_type'], 'model_has_roles_role_model_type_primary');
        });

        Schema::create($tableNames['role_has_permissions'], function (Blueprint $table) use ($tableNames): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->foreign('permission_id')->references('id')->on($tableNames['permissions'])->cascadeOnDelete();
            $table->foreign('role_id')->references('id')->on($tableNames['roles'])->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id'], 'role_has_permissions_permission_id_role_id_primary');
        });

        Schema::create('crs_users', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('email');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('remember_token', 100)->nullable();
            $table->string('avatar_path')->nullable();
            $table->timestamps();
            $table->unique(['email'], 'crs_users_email_unique');
        });

        Schema::create('partners', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('beneficiary_types', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('goals', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name', 100);
            $table->string('code', 3)->nullable();
            $table->unsignedBigInteger('main_category_id')->nullable();
            $table->timestamps();
            $table->unique(['name'], 'categories_name_unique');
            $table->foreign('main_category_id', 'categories_main_category_id_foreign')->references('id')->on('categories')->nullOnDelete();
        });

        Schema::create('donation_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name', 100);
            $table->unsignedBigInteger('main_category_id')->nullable();
            $table->timestamps();
            $table->unique(['name'], 'donation_categories_name_unique');
            $table->foreign('main_category_id', 'donation_categories_main_category_id_foreign')->references('id')->on('donation_categories')->nullOnDelete();
        });

        Schema::create('country_states', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('source_id')->nullable();
            $table->char('country_code', 2);
            $table->string('name');
            $table->string('code', 16)->nullable();
            $table->unique(['country_code', 'name'], 'country_states_country_code_name_unique');
            $table->index(['source_id'], 'country_states_source_id_index');
            $table->index(['country_code'], 'country_states_country_code_index');
        });

        Schema::create('country_cities', function (Blueprint $table): void {
            $table->id();
            $table->char('country_code', 2);
            $table->unsignedBigInteger('state_id')->nullable();
            $table->string('name');
            $table->unsignedInteger('population')->default(0);
            $table->index(['country_code', 'name'], 'country_cities_country_code_name_index');
            $table->foreign('state_id', 'country_cities_state_id_foreign')->references('id')->on('country_states')->nullOnDelete();
        });

        Schema::create('crs_projects', function (Blueprint $table): void {
            $table->id();
            $table->string('serial_no')->nullable();
            $table->string('project_code', 25)->nullable();
            $table->string('tenant_id')->nullable();
            $table->string('sub_code', 100);
            $table->text('title');
            $table->string('status')->nullable();
            $table->integer('completed_sections')->default(1);
            $table->integer('total_sections')->default(6);
            $table->text('status_note')->nullable();
            $table->string('country', 100)->nullable();
            $table->text('city')->nullable();
            $table->text('city_new')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('sub_category_id')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('office', 100)->nullable();
            $table->unsignedBigInteger('partner_id')->nullable();
            $table->boolean('report')->nullable();
            $table->boolean('interim_report')->default(0);
            $table->date('interim_report_due_date')->nullable();
            $table->date('completion_report_due_date')->nullable();
            $table->text('why_pendding')->nullable();
            $table->text('description')->nullable();
            $table->string('documents_link')->nullable();
            $table->string('media_link')->nullable();
            $table->string('air_link')->nullable();
            $table->enum('donate_type', ['Cash', 'In_kind']);
            $table->double('shelter')->nullable();
            $table->double('liters')->nullable();
            $table->double('wells')->nullable();
            $table->double('families_households')->nullable();
            $table->double('individuals')->nullable();
            $table->double('total_beneficiaries')->nullable();
            $table->double('meals')->nullable();
            $table->integer('food_parcel')->default(0);
            $table->double('meat_protein')->nullable();
            $table->double('masjid')->nullable();
            $table->double('orphans')->nullable();
            $table->double('award_amount')->nullable();
            $table->double('completion_amount')->nullable();
            $table->double('differentiation_reason')->nullable();
            $table->text('notes')->nullable();
            $table->string('expected_individuals')->nullable();
            $table->unsignedInteger('expected_households')->nullable();
            $table->timestamps();
            $table->string('donner_name', 200)->nullable();
            $table->double('container_order_num')->nullable();
            $table->string('valuation_link')->nullable();
            $table->string('bill_of_lading')->nullable();
            $table->string('delivery_confirmation')->nullable();
            $table->enum('project_type', ['planned', 'Emergency'])->nullable();
            $table->string('donation_for', 50)->nullable();
            $table->string('program_duration')->nullable();
            $table->string('program_for')->nullable();
            $table->string('sustainability')->nullable();
            $table->unsignedBigInteger('child_category_id')->nullable();
            $table->unsignedBigInteger('donation_category_id')->nullable();
            $table->unsignedBigInteger('donation_sub_category_id')->nullable();
            $table->text('donation_child_category_id')->nullable();
            $table->string('state', 200)->nullable();
            $table->string('region', 200)->nullable();
            $table->boolean('proposal')->default(0);
            $table->boolean('mou_fa')->default(0);
            $table->string('destination', 300)->nullable();
            $table->text('inkind_description')->nullable();
            $table->decimal('valuation', 15, 2)->nullable();
            $table->string('handling', 300)->nullable();
            $table->string('shipping', 300)->nullable();
            $table->text('tracking_link')->nullable();
            $table->string('tracking_number', 100)->nullable();
            $table->decimal('distribution_cost', 15, 2)->nullable()->default(0);
            $table->decimal('donor_cost', 15, 2)->nullable()->default(0);
            $table->unsignedInteger('boys')->nullable()->default(0);
            $table->unsignedInteger('girls')->nullable()->default(0);
            $table->unsignedInteger('elderly_male')->nullable()->default(0);
            $table->unsignedInteger('elderly_female')->nullable()->default(0);
            $table->unsignedInteger('adult_male')->nullable()->default(0);
            $table->unsignedInteger('adult_female')->nullable()->default(0);
            $table->unsignedInteger('mothers_and_newborns')->nullable()->default(0);
            $table->unsignedInteger('displaced_male')->nullable()->default(0);
            $table->unsignedInteger('displaced_female')->nullable()->default(0);
            $table->unsignedInteger('animals')->nullable()->default(0);
            $table->unsignedInteger('shelter_disabled')->nullable()->default(0);
            $table->unsignedInteger('water_truck')->nullable()->default(0);
            $table->unsignedInteger('water_bottles')->nullable()->default(0);
            $table->decimal('calories', 15, 2)->nullable()->default(0);
            $table->unsignedInteger('consultations')->nullable()->default(0);
            $table->unsignedInteger('surgeries')->nullable()->default(0);
            $table->unsignedInteger('trainees')->nullable()->default(0);
            $table->text('program_report_link')->nullable();
            $table->text('donation_description')->nullable();
            $table->double('cost_per_unit')->nullable();
            $table->softDeletes();
            $table->unsignedInteger('total_children')->default(0);
            $table->unsignedInteger('total_elderly')->default(0);
            $table->unsignedInteger('total_adults')->default(0);
            $table->unsignedInteger('total_displaced')->default(0);
            $table->boolean('objection')->default(0);
            $table->text('objection_reason')->nullable();
            $table->unique(['serial_no'], 'crs_projects_serial_no_unique');
            $table->unique(['project_code'], 'crs_projects_project_code_unique');
            $table->index(['deleted_at', 'start_date'], 'crs_projects_deleted_start_index');
            $table->index(['status', 'deleted_at', 'created_at'], 'crs_projects_status_deleted_created_index');
            $table->foreign('child_category_id', 'crs_projects_child_category_id_foreign')->references('id')->on('categories')->nullOnDelete();
            $table->foreign('donation_category_id', 'crs_projects_donation_category_id_foreign')->references('id')->on('donation_categories')->nullOnDelete();
            $table->foreign('donation_sub_category_id', 'crs_projects_donation_sub_category_id_foreign')->references('id')->on('donation_categories')->nullOnDelete();
            $table->foreign('sub_category_id', 'crs_projects_sub_category_id_foreign')->references('id')->on('categories')->nullOnDelete();
        });

        Schema::create('beneficiary_project', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('beneficiary_type_id');
            $table->unsignedBigInteger('project_id');
            $table->timestamps();
            $table->foreign('beneficiary_type_id', 'beneficiary_project_beneficiary_type_id_foreign')->references('id')->on('beneficiary_types')->cascadeOnDelete();
            $table->foreign('project_id', 'beneficiary_project_project_id_foreign')->references('id')->on('crs_projects')->cascadeOnDelete();
        });

        Schema::create('goal_project', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('goal_id');
            $table->unsignedBigInteger('project_id');
            $table->timestamps();
            $table->foreign('goal_id', 'goal_project_goal_id_foreign')->references('id')->on('goals')->cascadeOnDelete();
            $table->foreign('project_id', 'goal_project_project_id_foreign')->references('id')->on('crs_projects')->cascadeOnDelete();
        });

        Schema::create('nationality_project', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->string('nationality_code', 5);
            $table->integer('count')->default(1);
            $table->timestamps();
            $table->unsignedInteger('families_households')->nullable()->default(0);
            $table->unsignedInteger('individuals')->nullable()->default(0);
            $table->unsignedInteger('boys')->nullable()->default(0);
            $table->unsignedInteger('girls')->nullable()->default(0);
            $table->unsignedInteger('elderly_male')->nullable()->default(0);
            $table->unsignedInteger('elderly_female')->nullable()->default(0);
            $table->unsignedInteger('adult_male')->nullable()->default(0);
            $table->unsignedInteger('adult_female')->nullable()->default(0);
            $table->unsignedInteger('disabled_male')->nullable()->default(0);
            $table->unsignedInteger('disabled_female')->nullable()->default(0);
            $table->decimal('calories', 15, 2)->nullable()->default(0);
            $table->double('meals')->nullable()->default(0);
            $table->integer('food_parcel')->default(0);
            $table->double('meat_protein')->nullable()->default(0);
            $table->double('wells')->nullable()->default(0);
            $table->unsignedInteger('water_truck')->nullable()->default(0);
            $table->unsignedInteger('water_bottles')->nullable()->default(0);
            $table->double('liters')->nullable()->default(0);
            $table->unsignedInteger('consultations')->nullable()->default(0);
            $table->unsignedInteger('surgeries')->nullable()->default(0);
            $table->unsignedInteger('trainees')->nullable()->default(0);
            $table->double('shelter')->nullable()->default(0);
            $table->unsignedInteger('mothers_and_newborns')->nullable()->default(0);
            $table->unsignedInteger('animals')->nullable()->default(0);
            $table->double('orphans')->nullable()->default(0);
            $table->unsignedInteger('shelter_displaced')->nullable()->default(0);
            $table->double('masjid')->nullable()->default(0);
            $table->integer('total_children')->nullable()->default(0);
            $table->integer('total_adults')->nullable()->default(0);
            $table->integer('total_elderly')->nullable()->default(0);
            $table->integer('total_disabled')->nullable()->default(0);
            $table->unique(['project_id', 'nationality_code'], 'nationality_project_project_id_nationality_code_unique');
            $table->foreign('project_id', 'nationality_project_project_id_foreign')->references('id')->on('crs_projects')->cascadeOnDelete();
        });

        Schema::create('program_comments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('program_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->text('body');
            $table->boolean('mentions_all')->default(0);
            $table->timestamp('edited_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['program_id', 'created_at'], 'program_comments_program_id_created_at_index');
            $table->index(['program_id', 'parent_id'], 'program_comments_program_id_parent_id_index');
            $table->index(['user_id'], 'program_comments_user_id_index');
            $table->foreign('parent_id', 'program_comments_parent_id_foreign')->references('id')->on('program_comments')->cascadeOnDelete();
            $table->foreign('program_id', 'program_comments_program_id_foreign')->references('id')->on('crs_projects')->cascadeOnDelete();
            $table->foreign('user_id', 'program_comments_user_id_foreign')->references('id')->on('crs_users')->cascadeOnDelete();
        });

        Schema::create('comment_attachments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('comment_id');
            $table->string('disk')->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('stored_name');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamps();
            $table->index(['comment_id'], 'comment_attachments_comment_id_index');
            $table->foreign('comment_id', 'comment_attachments_comment_id_foreign')->references('id')->on('program_comments')->cascadeOnDelete();
        });

        Schema::create('comment_mentions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('comment_id');
            $table->unsignedBigInteger('mentioned_user_id');
            $table->timestamps();
            $table->unique(['comment_id', 'mentioned_user_id'], 'comment_mentions_comment_id_mentioned_user_id_unique');
            $table->index(['mentioned_user_id'], 'comment_mentions_mentioned_user_id_index');
            $table->foreign('comment_id', 'comment_mentions_comment_id_foreign')->references('id')->on('program_comments')->cascadeOnDelete();
            $table->foreign('mentioned_user_id', 'comment_mentions_mentioned_user_id_foreign')->references('id')->on('crs_users')->cascadeOnDelete();
        });

        Schema::create('program_comment_likes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('comment_id')->constrained('program_comments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('crs_users')->cascadeOnDelete();
            $table->timestamp('liked_at')->nullable();
            $table->unique(['comment_id', 'user_id']);
            $table->index(['comment_id', 'liked_at']);
        });

        Schema::create('program_discussion_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('program_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('muted_at')->nullable();
            $table->timestamp('followed_at')->nullable();
            $table->timestamp('last_read_at')->nullable();
            $table->timestamps();
            $table->unique(['program_id', 'user_id'], 'program_discussion_subscriptions_program_id_user_id_unique');
            $table->index(['program_id', 'muted_at'], 'program_discussion_subscriptions_program_id_muted_at_index');
            $table->index(['program_id', 'followed_at'], 'program_discussion_subscriptions_program_id_followed_at_index');
            $table->foreign('program_id', 'program_discussion_subscriptions_program_id_foreign')->references('id')->on('crs_projects')->cascadeOnDelete();
            $table->foreign('user_id', 'program_discussion_subscriptions_user_id_foreign')->references('id')->on('crs_users')->cascadeOnDelete();
        });

        Schema::create('report_histories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('title')->nullable();
            $table->json('filters')->nullable();
            $table->json('selected_columns')->nullable();
            $table->integer('results_count')->default(0);
            $table->timestamps();
            $table->foreign('user_id', 'report_histories_user_id_foreign')->references('id')->on('crs_users')->cascadeOnDelete();
        });

        Schema::create('saved_report_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->text('description')->nullable();
            $table->json('visible_filters');
            $table->json('default_columns')->nullable();
            $table->boolean('is_active')->default(1);
            $table->timestamps();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('is_global')->default(0);
            $table->foreign('user_id', 'saved_report_types_user_id_foreign')->references('id')->on('crs_users')->nullOnDelete();
        });

        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->string('subject_type')->nullable();
            $table->string('event')->nullable();
            $table->string('subject_id')->nullable();
            $table->string('causer_type')->nullable();
            $table->string('causer_id')->nullable();
            $table->json('properties')->nullable();
            $table->json('attribute_changes')->nullable();
            $table->char('batch_uuid', 36)->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id'], 'subject');
            $table->index(['causer_type', 'causer_id'], 'causer');
            $table->index(['log_name'], 'activity_log_log_name_index');
        });

        Schema::create('imports', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('file_name');
            $table->string('file_path');
            $table->string('importer');
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('total_rows');
            $table->unsignedInteger('successful_rows')->default(0);
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
            $table->foreign('user_id', 'imports_user_id_foreign')->references('id')->on('crs_users')->cascadeOnDelete();
        });

        Schema::create('exports', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('file_disk');
            $table->string('file_name')->nullable();
            $table->string('exporter');
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('total_rows');
            $table->unsignedInteger('successful_rows')->default(0);
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
            $table->foreign('user_id', 'exports_user_id_foreign')->references('id')->on('crs_users')->cascadeOnDelete();
        });

        Schema::create('failed_import_rows', function (Blueprint $table): void {
            $table->id();
            $table->json('data');
            $table->unsignedBigInteger('import_id');
            $table->text('validation_error')->nullable();
            $table->timestamps();
            $table->foreign('import_id', 'failed_import_rows_import_id_foreign')->references('id')->on('imports')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        $tableNames = config('permission.table_names');

        foreach ([
            'failed_import_rows', 'exports', 'imports', 'activity_log',
            'saved_report_types', 'report_histories', 'program_discussion_subscriptions',
            'program_comment_likes', 'comment_mentions', 'comment_attachments', 'program_comments',
            'nationality_project', 'goal_project', 'beneficiary_project', 'crs_projects',
            'country_cities', 'country_states', 'donation_categories', 'categories', 'goals',
            'beneficiary_types', 'partners', 'crs_users',
            $tableNames['role_has_permissions'], $tableNames['model_has_roles'],
            $tableNames['model_has_permissions'], $tableNames['roles'], $tableNames['permissions'],
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
