<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected function createViewIfNotBaseTable(string $viewName, string $sourceTable, string $selectSql): void
    {
        if (! Schema::hasTable($sourceTable)) {
            return;
        }

        $existing = DB::selectOne(
            "SELECT TABLE_TYPE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
            [$viewName]
        );

        if ($existing && strtoupper((string) $existing->TABLE_TYPE) === 'BASE TABLE') {
            return;
        }

        DB::statement("CREATE OR REPLACE VIEW `{$viewName}` AS {$selectSql}");
    }

    public function up(): void
    {
        // 1. hr_employees -> employees
        $this->createViewIfNotBaseTable('hr_employees', 'employees', "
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

        // 2. hr_employee_translations -> employee_translations
        $this->createViewIfNotBaseTable('hr_employee_translations', 'employee_translations', "
            SELECT
                `id`,
                `employee_id`,
                `locale`,
                `name`,
                `address_1` AS `address1`,
                `address_2` AS `address2`,
                NULL AS `created_at`,
                NULL AS `updated_at`
            FROM `employee_translations`
        ");

        // 3. hr_departments -> departments
        $this->createViewIfNotBaseTable('hr_departments', 'departments', "
            SELECT
                `id`,
                `code`,
                `branch_id`,
                `parent_id`,
                `manager_id`,
                `is_active`,
                `status`,
                `created_at`,
                `updated_at`,
                `deleted_at`
            FROM `departments`
        ");

        // 4. hr_department_translations -> department_translations
        $this->createViewIfNotBaseTable('hr_department_translations', 'department_translations', "
            SELECT
                `id`,
                `department_id`,
                `department_id` AS `hr_department_id`,
                `locale`,
                `name`,
                `title`,
                `description`,
                `created_at`,
                `updated_at`
            FROM `department_translations`
        ");

        // 5. hr_job_titles -> job_titles
        $this->createViewIfNotBaseTable('hr_job_titles', 'job_titles', "
            SELECT
                `id`,
                `code`,
                `department_id`,
                `department_id` AS `hr_department_id`,
                `status`,
                CASE WHEN `status` = 'active' THEN 1 ELSE 0 END AS `is_active`,
                `created_at`,
                `updated_at`,
                `deleted_at`
            FROM `job_titles`
        ");

        // 6. hr_job_title_translations -> job_title_translations
        $this->createViewIfNotBaseTable('hr_job_title_translations', 'job_title_translations', "
            SELECT
                `id`,
                `job_title_id`,
                `job_title_id` AS `hr_job_title_id`,
                `locale`,
                `name`,
                `name` AS `title`,
                `description`
            FROM `job_title_translations`
        ");

        // 7. hr_shifts -> shifts
        $this->createViewIfNotBaseTable('hr_shifts', 'shifts', "
            SELECT
                `id`,
                `code`,
                `start_time`,
                `end_time`,
                `total_hours`,
                `status`,
                CASE WHEN `status` = 'active' THEN 1 ELSE 0 END AS `is_active`,
                `created_at`,
                `updated_at`,
                `deleted_at`
            FROM `shifts`
        ");

        // 8. hr_shift_translations -> shift_translations
        $this->createViewIfNotBaseTable('hr_shift_translations', 'shift_translations', "
            SELECT
                `id`,
                `shift_id`,
                `shift_id` AS `hr_shift_id`,
                `locale`,
                `name`,
                `name` AS `title`,
                `description`,
                `created_at`,
                `updated_at`
            FROM `shift_translations`
        ");
    }

    public function down(): void
    {
        foreach ([
            'hr_shift_translations',
            'hr_shifts',
            'hr_job_title_translations',
            'hr_job_titles',
            'hr_department_translations',
            'hr_departments',
            'hr_employee_translations',
            'hr_employees',
        ] as $view) {
            DB::statement("DROP VIEW IF EXISTS `{$view}`");
        }
    }
};
