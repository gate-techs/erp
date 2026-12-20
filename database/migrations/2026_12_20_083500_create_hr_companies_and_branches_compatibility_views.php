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
        // 1. hr_companies -> entities
        $this->createViewIfNotBaseTable('hr_companies', 'entities', "
            SELECT
                `id`,
                'nursery' AS `source_type`,
                `nursery_id` AS `source_id`,
                CASE WHEN `status` = 'active' THEN 1 ELSE 0 END AS `is_active`,
                `created_at`,
                `updated_at`,
                `deleted_at`
            FROM `entities`
        ");

        // 2. hr_company_translations -> entity_translations
        $this->createViewIfNotBaseTable('hr_company_translations', 'entity_translations', "
            SELECT
                `id`,
                `entity_id` AS `company_id`,
                `locale`,
                `name`,
                NULL AS `created_at`,
                NULL AS `updated_at`
            FROM `entity_translations`
        ");

        // 3. hr_branches -> nurseries (branches where parent_id IS NOT NULL)
        $this->createViewIfNotBaseTable('hr_branches', 'nurseries', "
            SELECT
                `id`,
                `parent_id` AS `company_id`,
                'nursery' AS `source_type`,
                `id` AS `source_id`,
                `whatsapp_number` AS `phone`,
                CASE WHEN `status` = 1 THEN 1 ELSE 0 END AS `is_active`,
                `created_at`,
                `updated_at`,
                `deleted_at`
            FROM `nurseries`
            WHERE `parent_id` IS NOT NULL
        ");

        // 4. hr_branch_translations -> nursery_translations
        $this->createViewIfNotBaseTable('hr_branch_translations', 'nursery_translations', "
            SELECT
                `id`,
                `nursery_id` AS `branch_id`,
                `locale`,
                COALESCE(`name`, `title`) AS `name`,
                NULL AS `address`,
                `created_at`,
                `updated_at`
            FROM `nursery_translations`
        ");

        // 5. Refresh hr_departments view to include company_id for legacy Astro HR department queries
        $this->createViewIfNotBaseTable('hr_departments', 'departments', "
            SELECT
                `id`,
                `code`,
                COALESCE(`nursery_id`, 1) AS `company_id`,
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
    }

    public function down(): void
    {
        foreach ([
            'hr_branch_translations',
            'hr_branches',
            'hr_company_translations',
            'hr_companies',
        ] as $view) {
            DB::statement("DROP VIEW IF EXISTS `{$view}`");
        }
    }
};
