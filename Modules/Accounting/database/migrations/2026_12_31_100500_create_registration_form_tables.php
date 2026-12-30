<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registration forms and performance reports: what the entries do not say about a form (branch, stage,
 * how the family heard about us, withdrawal), and the target and region of each branch. A branch is its cost center.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_registration_form_details', function (Blueprint $table) {
            $table->id();
            $table->string('form_code', 100)->unique('arfd_form_code_unique');
            $table->string('student_code', 30)->index('arfd_student_code_index');
            // Some students of the old system are not in this one, so their names are kept here
            $table->string('student_name', 191)->nullable();
            $table->string('student_name_en', 191)->nullable();
            $table->string('guardian_name', 191)->nullable();
            $table->string('academic_year', 9);
            $table->foreignId('cost_center_id')->constrained('accounting_cost_centers', 'id', 'arfd_cost_center_fk')->restrictOnDelete();
            $table->string('stage', 30)->nullable();
            $table->string('category', 100)->nullable();
            $table->boolean('is_withdrawal')->default(false);
            $table->date('withdrawal_date')->nullable();
            $table->date('form_date')->nullable();
            $table->timestamps();

            $table->index(['academic_year', 'cost_center_id'], 'arfd_year_cost_center_index');
        });

        Schema::create('accounting_registration_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cost_center_id')->constrained('accounting_cost_centers', 'id', 'art_cost_center_fk')->cascadeOnDelete();
            $table->string('academic_year', 9);
            $table->unsignedInteger('target');
            $table->timestamps();

            $table->unique(['cost_center_id', 'academic_year'], 'art_cost_center_year_unique');
        });

        Schema::table('accounting_cost_centers', function (Blueprint $table) {
            $table->unsignedTinyInteger('region')->nullable()->after('branch_id');
        });
    }

    public function down(): void
    {
        Schema::table('accounting_cost_centers', fn (Blueprint $table) => $table->dropColumn('region'));
        Schema::dropIfExists('accounting_registration_targets');
        Schema::dropIfExists('accounting_registration_form_details');
    }
};
