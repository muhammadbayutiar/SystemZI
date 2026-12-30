<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('evaluator_groups', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 30)->default('unit_admin')->index();
            $table->foreignId('organization_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('evaluator_group_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('evaluation_cycles', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->string('name');
            $table->string('status', 20)->default('draft')->index();
            $table->string('template_path')->nullable();
            $table->timestamps();
            $table->unique(['year', 'name']);
        });

        Schema::create('evaluation_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_cycle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('evaluator_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['evaluation_cycle_id', 'organization_unit_id'], 'assign_cycle_unit_uq');
            $table->index(['evaluation_cycle_id', 'evaluator_user_id'], 'assign_cycle_user_idx');
        });

        Schema::create('evaluation_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_cycle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('evaluation_criteria')->nullOnDelete();
            $table->string('sheet_name', 80);
            $table->unsignedInteger('source_row');
            $table->string('criterion_code', 80)->nullable();
            $table->text('label');
            $table->longText('guideline')->nullable();
            $table->decimal('weight', 12, 6)->nullable();
            $table->string('answer_type', 20)->nullable();
            $table->json('answer_options')->nullable();
            $table->boolean('is_scored')->default(false);
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->timestamps();
            $table->unique(['evaluation_cycle_id', 'sheet_name', 'source_row'], 'criteria_cycle_sheet_row_uq');
            $table->index(['evaluation_cycle_id', 'parent_id', 'display_order'], 'criteria_parent_order_idx');
        });

        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_cycle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('evaluator_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('draft')->index();
            $table->longText('revision_note')->nullable();
            $table->json('unit_summary')->nullable();
            $table->json('tpp_summary')->nullable();
            $table->timestamp('unit_submitted_at')->nullable();
            $table->timestamp('tpp_started_at')->nullable();
            $table->timestamp('tpp_submitted_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
            $table->unique(['evaluation_cycle_id', 'organization_unit_id'], 'eval_cycle_unit_uq');
            $table->index(['evaluation_cycle_id', 'evaluator_user_id', 'status'], 'eval_cycle_user_status_idx');
        });

        Schema::create('evaluation_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('evaluation_criterion_id')->constrained()->cascadeOnDelete();
            $table->text('unit_answer')->nullable();
            $table->decimal('unit_score', 12, 6)->nullable();
            $table->longText('unit_explanation')->nullable();
            $table->longText('unit_evidence')->nullable();
            $table->text('tpp_answer')->nullable();
            $table->decimal('tpp_score', 12, 6)->nullable();
            $table->longText('tpp_note')->nullable();
            $table->timestamps();
            $table->unique(['evaluation_id', 'evaluation_criterion_id'], 'evaluation_response_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluation_responses');
        Schema::dropIfExists('evaluations');
        Schema::dropIfExists('evaluation_criteria');
        Schema::dropIfExists('evaluation_assignments');
        Schema::dropIfExists('evaluation_cycles');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_unit_id');
            $table->dropConstrainedForeignId('evaluator_group_id');
            $table->dropColumn('role');
        });

        Schema::dropIfExists('evaluator_groups');
        Schema::dropIfExists('organization_units');
    }
};
