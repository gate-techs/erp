<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employees')) {
            return;
        }

        $existing = DB::selectOne(
            'SELECT TABLE_TYPE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['hr_employees']
        );

        if ($existing && strtoupper((string) $existing->TABLE_TYPE) === 'BASE TABLE') {
            return;
        }

        DB::statement("
            CREATE OR REPLACE VIEW `hr_employees` AS
            SELECT
                `id`,
                `user_id`,
                `employee_code` AS `code`,
                `email`,
                `phone` AS `mobile`,
                `phone`,
                `gender`,
                `marital_status`,
                `national_id`,
                `blood_type`,
                `passport_number`,
                `passport_issue_date`,
                `passport_expiry_date`,
                `avatar`,
                `date_of_birth` AS `birthdate`,
                `shift_id`,
                `hire_date`,
                `employment_type`,
                `primary_branch_id` AS `branch_id`,
                `department_id` AS `hr_department_id`,
                `department_id`,
                `job_title_id`,
                `manager_id` AS `direct_manager_id`,
                `city`,
                `emergency_contact_name`,
                `emergency_contact_relation`,
                `emergency_contact_phone`,
                `bank_id`,
                `bank_branch_id`,
                `account_holder_name` AS `bank_account_holder`,
                `account_number` AS `bank_account_number`,
                `basic_salary` AS `base_salary`,
                `daily_working_hours` AS `hours_per_day`,
                `status`,
                CASE WHEN `status` = 'active' THEN 1 ELSE 0 END AS `is_active`,
                `created_at`,
                `updated_at`,
                `deleted_at`
            FROM `employees`
        ");
    }

    public function down(): void
    {
        // Keep hr_employees view managed by 2026_12_17_100000_create_hr_employees_compatibility_view
    }
};
