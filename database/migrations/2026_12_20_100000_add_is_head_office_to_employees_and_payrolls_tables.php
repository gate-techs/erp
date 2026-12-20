<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('employees') && !Schema::hasColumn('employees', 'is_head_office')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->boolean('is_head_office')
                    ->default(false)
                    ->after('is_attendance_exempt')
                    ->index();
            });
        }

        if (Schema::hasTable('hr_payrolls') && !Schema::hasColumn('hr_payrolls', 'is_head_office')) {
            Schema::table('hr_payrolls', function (Blueprint $table) {
                $table->boolean('is_head_office')
                    ->default(false)
                    ->after('branch_id')
                    ->index();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'is_head_office')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropIndex(['is_head_office']);
                $table->dropColumn('is_head_office');
            });
        }

        if (Schema::hasTable('hr_payrolls') && Schema::hasColumn('hr_payrolls', 'is_head_office')) {
            Schema::table('hr_payrolls', function (Blueprint $table) {
                $table->dropIndex(['is_head_office']);
                $table->dropColumn('is_head_office');
            });
        }
    }
};
