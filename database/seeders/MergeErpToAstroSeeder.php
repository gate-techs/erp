<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Merges HR, Accounting, Employee Users, and Roles & Permissions from the ERP database
 * into the legacy AstroLeaders database (`api_astro`) safely and idempotently.
 *
 * Usage:
 *   Set .env DB_DATABASE=api_astro (target) and MERGE_SOURCE_DB=erp (source), then run:
 *   php artisan db:seed --class=MergeErpToAstroSeeder
 */
class MergeErpToAstroSeeder extends Seeder
{
    private const SOURCE_CONN = 'erp_merge_source';

    /** @var array<int, int> */
    private array $userIdMap = [];

    /** @var array<int, int> */
    private array $deptIdMap = [];

    /** @var array<int, int> */
    private array $branchIdMap = [];

    /** @var array<int, int> */
    private array $nurseryIdMap = [1 => 1];

    /** @var array<int, int> */
    private array $roleIdMap = [];

    /** @var array<int, int> */
    private array $permIdMap = [];

    /**
     * All HR & Accounting tables to recreate & copy from source DB
     * (excluding `departments` and `department_translations`, which are upgraded & merged in place).
     */
    private const HR_AND_ACCOUNTING_TABLES = [
        // HR tables (48 tables)
        'job_titles',
        'job_title_translations',
        'hr_settings',
        'hr_setting_translations',
        'shifts',
        'shift_translations',
        'work_schedules',
        'work_schedule_translations',
        'work_schedule_days',
        'official_holidays',
        'official_holiday_translations',
        'employees',
        'employee_translations',
        'employee_branches',
        'employee_documents',
        'biometric_devices',
        'attendance_raw_logs',
        'attendances',
        'hr_leave_requests',
        'hr_permission_requests',
        'hr_loans',
        'hr_loan_installments',
        'hr_rewards',
        'hr_penalties',
        'hr_payrolls',
        'hr_payroll_items',
        'hr_eos_rules',
        'hr_sick_leave_tiers',
        'hr_work_policies',
        'hr_workforce_plans',
        'hr_workforce_plan_items',
        'hr_job_requisitions',
        'hr_job_openings',
        'hr_job_opening_translations',
        'hr_candidates',
        'hr_job_applications',
        'hr_interviews',
        'hr_interview_interviewers',
        'hr_interview_evaluations',
        'hr_job_offers',
        'hr_onboardings',
        'hr_onboarding_tasks',
        'hr_exit_clearances',
        'hr_exit_clearance_approvals',
        'hr_deduction_approvals',
        'hr_approval_steps',
        'hr_astro_listens',
        // Accounting tables (19 tables)
        'entities',
        'entity_translations',
        'accounts',
        'account_translations',
        'fiscal_years',
        'fiscal_year_translations',
        'accounting_lock_dates',
        'accounting_lock_exceptions',
        'accounting_cost_centers',
        'accounting_cost_center_translations',
        'journals',
        'journal_translations',
        'journal_entries',
        'journal_entry_lines',
        'cash_accounts',
        'cash_account_translations',
        'bank_reconciliations',
        'bank_reconciliation_items',
        'accounting_payment_matchings',
    ];

    /**
     * Exact columns referencing `users.id` across HR & Accounting tables.
     */
    private const USER_COLUMNS = [
        'accounting_cost_centers' => ['created_by'],
        'accounting_lock_dates' => ['updated_by'],
        'accounting_lock_exceptions' => ['user_id', 'created_by', 'revoked_by'],
        'accounting_payment_matchings' => ['matched_by'],
        'accounts' => ['created_by'],
        'attendance_raw_logs' => ['created_by'],
        'attendances' => ['adjusted_by', 'created_by'],
        'bank_reconciliation_items' => ['created_by'],
        'bank_reconciliations' => ['reconciled_by', 'created_by', 'updated_by'],
        'biometric_devices' => ['created_by'],
        'cash_accounts' => ['responsible_user_id', 'created_by'],
        'employees' => ['user_id', 'created_by'],
        'entities' => ['created_by'],
        'fiscal_years' => ['created_by', 'closed_by'],
        'hr_approval_steps' => ['approver_user_id', 'acted_by'],
        'hr_astro_listens' => ['user_id', 'replied_by'],
        'hr_candidates' => ['created_by'],
        'hr_deduction_approvals' => ['hr_approved_by', 'ceo_approved_by'],
        'hr_exit_clearance_approvals' => ['approved_by'],
        'hr_exit_clearances' => ['final_approved_by', 'created_by', 'updated_by'],
        'hr_interviews' => ['created_by'],
        'hr_job_applications' => ['created_by'],
        'hr_job_offers' => ['approved_by', 'created_by'],
        'hr_job_openings' => ['created_by', 'published_by'],
        'hr_job_requisitions' => ['requested_by', 'approved_by', 'created_by'],
        'hr_leave_requests' => ['manager_approved_by', 'hr_approved_by', 'created_by', 'updated_by'],
        'hr_loans' => ['created_by', 'manager_approved_by', 'hr_approved_by'],
        'hr_onboardings' => ['created_by'],
        'hr_payrolls' => ['approved_by', 'paid_by', 'cancelled_by', 'created_by'],
        'hr_penalties' => ['approved_by', 'deducted_by', 'cancelled_by', 'created_by'],
        'hr_permission_requests' => ['created_by', 'manager_approved_by', 'hr_approved_by'],
        'hr_rewards' => ['approved_by', 'paid_by', 'rejected_by', 'created_by'],
        'hr_settings' => ['created_by'],
        'hr_workforce_plans' => ['created_by', 'approved_by'],
        'job_titles' => ['created_by'],
        'journal_entries' => ['posted_by', 'created_by', 'updated_by'],
        'journals' => ['created_by'],
        'official_holidays' => ['created_by'],
        'shifts' => ['created_by'],
        'work_schedules' => ['created_by'],
    ];

    /**
     * Exact columns referencing `departments.id` across HR & Accounting tables.
     */
    private const DEPARTMENT_COLUMNS = [
        'employees' => ['department_id'],
        'hr_exit_clearances' => ['department_id'],
        'hr_job_offers' => ['department_id'],
        'hr_job_openings' => ['department_id'],
        'hr_job_requisitions' => ['department_id'],
        'hr_onboardings' => ['department_id'],
        'hr_workforce_plan_items' => ['department_id'],
        'job_titles' => ['department_id'],
        'work_schedules' => ['department_id'],
    ];

    /**
     * Exact columns referencing `nursery_branches.id` (mapped to `nurseries.id` in legacy DB).
     */
    private const BRANCH_COLUMNS = [
        'accounting_cost_centers' => ['branch_id'],
        'biometric_devices' => ['branch_id'],
        'employee_branches' => ['branch_id'],
        'employees' => ['primary_branch_id'],
        'hr_job_openings' => ['branch_id'],
        'hr_job_requisitions' => ['branch_id'],
        'hr_payrolls' => ['branch_id'],
        'hr_workforce_plan_items' => ['branch_id'],
        'official_holidays' => ['branch_id'],
        'work_schedules' => ['branch_id'],
    ];

    /**
     * Exact columns referencing `nurseries.id`.
     */
    private const NURSERY_COLUMNS = [
        'entities' => ['nursery_id'],
    ];

    public function run(): void
    {
        $targetDb = DB::connection()->getDatabaseName();
        $sourceDb = env('MERGE_SOURCE_DB', 'erp');

        if ($targetDb === $sourceDb) {
            throw new \RuntimeException(
                "Safety abort: target DB ({$targetDb}) and source DB ({$sourceDb}) are identical! " .
                "Set DB_DATABASE to the legacy DB (e.g. api_astro) and MERGE_SOURCE_DB to the ERP DB (e.g. erp)."
            );
        }

        $this->configureSourceConnection($sourceDb);

        $this->command?->info("Starting merge: [{$sourceDb}] -> [{$targetDb}]");

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            $this->buildBranchAndNurseryMap();
            $this->upgradeAndMergeUsers();
            $this->upgradeAndMergeDepartments();
            $this->dropLegacyHrAndAccountingTables($targetDb);
            $this->copyHrAndAccountingTables($sourceDb);
            $this->upgradeAndMergeRolesAndPermissions();
            $this->ensureNurseryCompatibilityViews();
            $this->copyErpNotifications($sourceDb);
            $this->ensureLaravelInfraTables($sourceDb);
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        if (class_exists(PermissionRegistrar::class)) {
            try {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            } catch (\Throwable) {
                // Ignore if cache store is unavailable during CLI seeding
            }
        }

        $this->command?->info("Merge completed successfully: [{$sourceDb}] -> [{$targetDb}]");
    }

    private function configureSourceConnection(string $sourceDb): void
    {
        $base = config('database.connections.' . config('database.default'));
        Config::set('database.connections.' . self::SOURCE_CONN, array_merge($base, [
            'host' => env('MERGE_SOURCE_DB_HOST', $base['host'] ?? '127.0.0.1'),
            'port' => env('MERGE_SOURCE_DB_PORT', $base['port'] ?? '3306'),
            'database' => $sourceDb,
            'username' => env('MERGE_SOURCE_DB_USERNAME', $base['username'] ?? 'root'),
            'password' => env('MERGE_SOURCE_DB_PASSWORD', $base['password'] ?? ''),
        ]));
        DB::purge(self::SOURCE_CONN);
    }

    /**
     * Map ERP nursery_branches (1=Abu Fatira, 2=Al Zahraa) -> legacy nurseries IDs (18, 4).
     */
    private function buildBranchAndNurseryMap(): void
    {
        $abuFatira = DB::table('nursery_translations')
            ->where('locale', 'en')
            ->whereRaw('LOWER(title) LIKE ?', ['%abu fatira%'])
            ->value('nursery_id');

        $alZahraa = DB::table('nursery_translations')
            ->where('locale', 'en')
            ->whereRaw('LOWER(title) LIKE ?', ['%zahraa%'])
            ->value('nursery_id');

        $this->branchIdMap = [
            1 => (int) ($abuFatira ?: 18),
            2 => (int) ($alZahraa ?: 4),
        ];

        $this->command?->line(
            "  [1/7] Branch map ready: ERP branch #1 -> legacy nursery #{$this->branchIdMap[1]}, " .
            "ERP branch #2 -> legacy nursery #{$this->branchIdMap[2]}"
        );
    }

    /**
     * Upgrade `users` table with missing nullable ERP columns and merge ERP users by email/mobile/username.
     */
    private function upgradeAndMergeUsers(): void
    {
        $colsToAdd = [
            'user_type' => "VARCHAR(50) NULL AFTER `id`",
            'username' => "VARCHAR(191) NULL AFTER `name`",
            'phone' => "VARCHAR(50) NULL AFTER `email`",
            'is_active' => "TINYINT(1) NOT NULL DEFAULT 1 AFTER `password`",
            'avatar' => "VARCHAR(255) NULL AFTER `is_active`",
            'last_login_ip' => "VARCHAR(45) NULL AFTER `remember_token`",
            'last_login_country' => "VARCHAR(10) NULL AFTER `last_login_ip`",
            'last_login_at' => "TIMESTAMP NULL AFTER `last_login_country`",
        ];

        $existingCols = array_flip(Schema::getColumnListing('users'));
        foreach ($colsToAdd as $col => $definition) {
            if (! isset($existingCols[$col])) {
                DB::statement("ALTER TABLE `users` ADD COLUMN `{$col}` {$definition}");
            }
        }

        // Tag pre-existing legacy users as 'old' and newly inserted ERP users as 'new'
        if (! isset($existingCols['source'])) {
            DB::statement("ALTER TABLE `users` ADD COLUMN `source` VARCHAR(10) NOT NULL DEFAULT 'old' AFTER `user_type`");
            DB::statement("ALTER TABLE `users` MODIFY COLUMN `source` VARCHAR(10) NOT NULL DEFAULT 'new'");
        }

        // Index existing target users for fast matching (email, last-8-digit mobile/phone, username, normalized name)
        $targetUsers = DB::table('users')->select('id', 'name', 'email', 'mobile', 'phone', 'username')->get();
        $byEmail = [];
        $byMobile = [];
        $byUsername = [];
        $byNormName = [];

        $normalizeName = static function (?string $name): string {
            $s = mb_strtolower(trim((string) $name), 'UTF-8');
            $s = str_replace(['أ', 'إ', 'آ', 'ى', 'ة', 'ـ'], ['ا', 'ا', 'ا', 'ي', 'ه', ''], $s);
            return preg_replace('/\s+/u', ' ', $s) ?? '';
        };
        $last8Digits = static function (?string $raw): string {
            $d = preg_replace('/\D+/', '', (string) $raw) ?? '';
            return strlen($d) >= 8 ? substr($d, -8) : '';
        };

        foreach ($targetUsers as $u) {
            $em = strtolower(trim((string) ($u->email ?? '')));
            if ($em !== '') {
                $byEmail[$em] = (int) $u->id;
            }
            foreach ([$u->mobile ?? '', $u->phone ?? ''] as $rawPhone) {
                $l8 = $last8Digits($rawPhone);
                if ($l8 !== '' && $l8 !== '12345678' && ! isset($byMobile[$l8])) {
                    $byMobile[$l8] = (int) $u->id;
                }
            }
            $un = strtolower(trim((string) ($u->username ?? '')));
            if ($un !== '') {
                $byUsername[$un] = (int) $u->id;
            }
            $nn = $normalizeName($u->name ?? '');
            if (mb_strlen($nn, 'UTF-8') >= 5 && ! isset($byNormName[$nn])) {
                $byNormName[$nn] = (int) $u->id;
            }
        }

        // Preload source employee contact info & translations (since ERP stores employee phones in `employees.phone`)
        $srcEmpContacts = [];
        if (Schema::connection(self::SOURCE_CONN)->hasTable('employees')) {
            foreach (DB::connection(self::SOURCE_CONN)->table('employees')->whereNotNull('user_id')->select('id', 'user_id', 'phone', 'alternate_phone', 'email')->get() as $emp) {
                $srcEmpContacts[(int) $emp->user_id] = [
                    'emp_id' => (int) $emp->id,
                    'phones' => array_filter([$emp->phone, $emp->alternate_phone]),
                    'email' => $emp->email,
                ];
            }
        }
        $srcEmpNames = [];
        if (Schema::connection(self::SOURCE_CONN)->hasTable('employee_translations')) {
            foreach (DB::connection(self::SOURCE_CONN)->table('employee_translations')->select('employee_id', 'name')->get() as $et) {
                $srcEmpNames[(int) $et->employee_id][] = $et->name;
            }
        }

        $sourceUsers = DB::connection(self::SOURCE_CONN)->table('users')->orderBy('id')->get();
        $matched = 0;
        $inserted = 0;

        foreach ($sourceUsers as $su) {
            $empInfo = $srcEmpContacts[(int) $su->id] ?? null;

            $emails = array_filter([
                strtolower(trim((string) ($su->email ?? ''))),
                strtolower(trim((string) ($empInfo['email'] ?? ''))),
            ]);
            $phones = array_filter(array_merge(
                [$su->phone ?? ''],
                $empInfo['phones'] ?? []
            ));
            $un = strtolower(trim((string) ($su->username ?? '')));
            $names = array_filter(array_merge(
                [$su->name ?? ''],
                $empInfo ? ($srcEmpNames[$empInfo['emp_id']] ?? []) : []
            ));

            $targetId = null;
            foreach ($emails as $em) {
                if (isset($byEmail[$em])) {
                    $targetId = $byEmail[$em];
                    break;
                }
            }
            if ($targetId === null) {
                foreach ($phones as $ph) {
                    $l8 = $last8Digits($ph);
                    if ($l8 !== '' && $l8 !== '12345678' && isset($byMobile[$l8])) {
                        $targetId = $byMobile[$l8];
                        break;
                    }
                }
            }
            if ($targetId === null && $un !== '' && isset($byUsername[$un])) {
                $targetId = $byUsername[$un];
            }
            if ($targetId === null) {
                foreach ($names as $nm) {
                    $nn = $normalizeName($nm);
                    if (mb_strlen($nn, 'UTF-8') >= 5 && isset($byNormName[$nn])) {
                        $targetId = $byNormName[$nn];
                        break;
                    }
                }
            }

            if ($targetId !== null) {
                // Enrich existing target user with ERP-specific fields without clobbering legacy auth/data
                DB::table('users')->where('id', $targetId)->update([
                    'user_type' => $su->user_type ?? 'employee',
                    'username' => DB::raw("COALESCE(`username`, " . DB::getPdo()->quote((string) ($su->username ?? '')) . ")"),
                    'phone' => DB::raw("COALESCE(`phone`, " . ($su->phone ? DB::getPdo()->quote($su->phone) : 'NULL') . ")"),
                    'is_active' => (int) ($su->is_active ?? 1),
                    'avatar' => DB::raw("COALESCE(`avatar`, " . ($su->avatar ? DB::getPdo()->quote($su->avatar) : 'NULL') . ")"),
                ]);
                $this->userIdMap[(int) $su->id] = $targetId;
                $matched++;
            } else {
                $primaryPhone = $su->phone ?: ($empInfo['phones'][0] ?? null);
                $newId = DB::table('users')->insertGetId([
                    'user_type' => $su->user_type ?? 'employee',
                    'source' => 'new',
                    'name' => $su->name ?? 'Employee',
                    'username' => $su->username,
                    'email' => $su->email,
                    'phone' => $primaryPhone,
                    'mobile' => $primaryPhone,
                    'email_verified_at' => $su->email_verified_at,
                    'password' => $su->password,
                    'is_active' => (int) ($su->is_active ?? 1),
                    'status' => (int) ($su->is_active ?? 1),
                    'avatar' => $su->avatar,
                    'locale' => $su->locale ?? 'ar',
                    'remember_token' => $su->remember_token,
                    'last_login_ip' => $su->last_login_ip ?? null,
                    'last_login_country' => $su->last_login_country ?? null,
                    'last_login_at' => $su->last_login_at ?? null,
                    'created_at' => $su->created_at ?? now(),
                    'updated_at' => $su->updated_at ?? now(),
                    'deleted_at' => $su->deleted_at,
                ]);
                $this->userIdMap[(int) $su->id] = (int) $newId;
                foreach ($emails as $em) {
                    $byEmail[$em] = (int) $newId;
                }
                foreach ($phones as $ph) {
                    $l8 = $last8Digits($ph);
                    if ($l8 !== '' && $l8 !== '12345678') {
                        $byMobile[$l8] = (int) $newId;
                    }
                }
                if ($un !== '') {
                    $byUsername[$un] = (int) $newId;
                }
                foreach ($names as $nm) {
                    $nn = $normalizeName($nm);
                    if (mb_strlen($nn, 'UTF-8') >= 5) {
                        $byNormName[$nn] = (int) $newId;
                    }
                }
                $inserted++;
            }
        }

        $this->command?->line("  [2/7] Users merged: {$matched} matched, {$inserted} inserted (total mapped: " . count($this->userIdMap) . ")");
    }

    /**
     * Preserve legacy `departments` (IDs 1..3), add `parent_id` and ERP columns, and merge ERP departments.
     */
    private function upgradeAndMergeDepartments(): void
    {
        $deptColsToAdd = [
            'code' => "VARCHAR(50) NULL AFTER `id`",
            'nursery_id' => "BIGINT UNSIGNED NULL AFTER `code`",
            'branch_id' => "BIGINT UNSIGNED NULL AFTER `nursery_id`",
            'parent_id' => "BIGINT UNSIGNED NULL AFTER `branch_id`",
            'status' => "VARCHAR(20) NOT NULL DEFAULT 'active' AFTER `is_active`",
            'created_by' => "BIGINT UNSIGNED NULL AFTER `status`",
        ];

        $existingDeptCols = array_flip(Schema::getColumnListing('departments'));
        foreach ($deptColsToAdd as $col => $definition) {
            if (! isset($existingDeptCols[$col])) {
                DB::statement("ALTER TABLE `departments` ADD COLUMN `{$col}` {$definition}");
            }
        }

        // Upgrade `department_translations` to have both `title`/`body` (legacy) and `name`/`description` (ERP)
        $transColsToAdd = [
            'name' => "VARCHAR(191) NULL AFTER `locale`",
            'description' => "TEXT NULL AFTER `name`",
        ];
        $existingTransCols = array_flip(Schema::getColumnListing('department_translations'));
        foreach ($transColsToAdd as $col => $definition) {
            if (! isset($existingTransCols[$col])) {
                DB::statement("ALTER TABLE `department_translations` ADD COLUMN `{$col}` {$definition}");
            }
        }

        // Backfill `name` from `title` for existing legacy departments so ERP views can display them
        DB::statement("UPDATE `department_translations` SET `name` = `title` WHERE `name` IS NULL AND `title` IS NOT NULL");

        $srcDepts = DB::connection(self::SOURCE_CONN)->table('departments')->orderBy('id')->get();
        $srcTrans = DB::connection(self::SOURCE_CONN)->table('department_translations')->get()->groupBy('department_id');

        // Pass 1: Insert or find by `code` (parent_id set in Pass 2)
        foreach ($srcDepts as $d) {
            $existingId = $d->code
                ? DB::table('departments')->where('code', $d->code)->value('id')
                : null;

            $payload = [
                'code' => $d->code,
                'nursery_id' => $d->nursery_id ? ($this->nurseryIdMap[(int) $d->nursery_id] ?? $d->nursery_id) : null,
                'branch_id' => $d->branch_id ? ($this->branchIdMap[(int) $d->branch_id] ?? $d->branch_id) : null,
                'manager_id' => $d->manager_id ? ($this->userIdMap[(int) $d->manager_id] ?? null) : null,
                'sort' => 0,
                'is_active' => ($d->status ?? 'active') === 'active' ? 1 : 0,
                'status' => $d->status ?? 'active',
                'created_by' => $d->created_by ? ($this->userIdMap[(int) $d->created_by] ?? null) : null,
                'created_at' => $d->created_at ?? now(),
                'updated_at' => $d->updated_at ?? now(),
                'deleted_at' => $d->deleted_at,
            ];

            if ($existingId) {
                DB::table('departments')->where('id', $existingId)->update($payload);
                $targetDeptId = (int) $existingId;
            } else {
                $targetDeptId = (int) DB::table('departments')->insertGetId($payload);
            }

            $this->deptIdMap[(int) $d->id] = $targetDeptId;

            // Merge translations
            foreach (($srcTrans[$d->id] ?? collect()) as $t) {
                DB::table('department_translations')->updateOrInsert(
                    ['department_id' => $targetDeptId, 'locale' => $t->locale],
                    [
                        'name' => $t->name,
                        'title' => $t->name,
                        'description' => $t->description,
                        'body' => $t->description,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }
        }

        // Pass 2: Remap `parent_id`
        foreach ($srcDepts as $d) {
            if ($d->parent_id && isset($this->deptIdMap[(int) $d->parent_id])) {
                DB::table('departments')
                    ->where('id', $this->deptIdMap[(int) $d->id])
                    ->update(['parent_id' => $this->deptIdMap[(int) $d->parent_id]]);
            }
        }

        $this->command?->line("  [3/7] Departments upgraded & merged: " . count($this->deptIdMap) . " ERP departments added alongside legacy departments");
    }

    /**
     * Drop all legacy `hr_*` and `acc_*` tables from the target DB.
     */
    private function dropLegacyHrAndAccountingTables(string $targetDb): void
    {
        $rows = DB::select(
            "SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ? AND (TABLE_NAME LIKE 'hr\\_%' OR TABLE_NAME LIKE 'acc\\_%')",
            [$targetDb]
        );

        $dropped = 0;
        foreach ($rows as $row) {
            DB::statement("DROP TABLE IF EXISTS `{$row->TABLE_NAME}`");
            $dropped++;
        }

        $this->command?->line("  [4/7] Dropped {$dropped} legacy hr_* / acc_* tables from target DB");
    }

    /**
     * Recreate and copy all HR (48) & Accounting (19) tables from source DB with remapped IDs.
     */
    private function copyHrAndAccountingTables(string $sourceDb): void
    {
        $srcTableSet = array_flip(
            array_map(
                fn($r) => array_values((array) $r)[0],
                DB::connection(self::SOURCE_CONN)->select('SHOW TABLES')
            )
        );

        $copiedTables = 0;
        $copiedRows = 0;

        foreach (self::HR_AND_ACCOUNTING_TABLES as $table) {
            if (! isset($srcTableSet[$table])) {
                continue;
            }

            // 1. Get CREATE TABLE DDL from source
            $createRow = DB::connection(self::SOURCE_CONN)->selectOne("SHOW CREATE TABLE `{$sourceDb}`.`{$table}`");
            $ddl = $createRow->{'Create Table'};

            // Remove inline FOREIGN KEY constraints so cross-table/legacy differences don't block inserts
            $ddl = preg_replace('/,\s*CONSTRAINT\s+`[^`]+`\s+FOREIGN KEY\s*\([^)]+\)\s*REFERENCES\s+`[^`]+`\s*\([^)]+\)(?:\s+ON\s+(?:DELETE|UPDATE)\s+(?:CASCADE|SET NULL|RESTRICT|NO ACTION))*/i', '', $ddl);

            // Ensure integer PRIMARY KEY `id` has AUTO_INCREMENT
            if (preg_match('/PRIMARY KEY\s*\(`id`\)/i', $ddl) && ! preg_match('/`id`\s+[^\n,]*AUTO_INCREMENT/i', $ddl)) {
                $ddl = preg_replace('/(`id`\s+(?:big|medium|small|tiny)?int(?:\(\d+\))?(?:\s+unsigned)?\s+NOT NULL)(?!\s+AUTO_INCREMENT)/i', '$1 AUTO_INCREMENT', $ddl, 1);
            }

            DB::statement("DROP TABLE IF EXISTS `{$table}`");
            DB::statement($ddl);

            // 2. Copy data in chunks with ID remapping
            $userCols = self::USER_COLUMNS[$table] ?? [];
            $deptCols = self::DEPARTMENT_COLUMNS[$table] ?? [];
            $branchCols = self::BRANCH_COLUMNS[$table] ?? [];
            $nurseryCols = self::NURSERY_COLUMNS[$table] ?? [];

            $rows = DB::connection(self::SOURCE_CONN)->table($table)->get();
            if ($rows->isNotEmpty()) {
                $batch = [];
                foreach ($rows as $row) {
                    $arr = (array) $row;

                    foreach ($userCols as $col) {
                        if (array_key_exists($col, $arr) && $arr[$col] !== null) {
                            $arr[$col] = $this->userIdMap[(int) $arr[$col]] ?? null;
                        }
                    }
                    foreach ($deptCols as $col) {
                        if (array_key_exists($col, $arr) && $arr[$col] !== null) {
                            $arr[$col] = $this->deptIdMap[(int) $arr[$col]] ?? null;
                        }
                    }
                    foreach ($branchCols as $col) {
                        if (array_key_exists($col, $arr) && $arr[$col] !== null) {
                            $arr[$col] = $this->branchIdMap[(int) $arr[$col]] ?? $arr[$col];
                        }
                    }
                    foreach ($nurseryCols as $col) {
                        if (array_key_exists($col, $arr) && $arr[$col] !== null) {
                            $arr[$col] = $this->nurseryIdMap[(int) $arr[$col]] ?? $arr[$col];
                        }
                    }

                    $batch[] = $arr;
                    if (count($batch) >= 500) {
                        DB::table($table)->insert($batch);
                        $copiedRows += count($batch);
                        $batch = [];
                    }
                }
                if ($batch !== []) {
                    DB::table($table)->insert($batch);
                    $copiedRows += count($batch);
                }
            }

            // 3. Ensure AUTO_INCREMENT is synced to MAX(id) + 1
            if (Schema::hasColumn($table, 'id')) {
                $maxId = (int) DB::table($table)->max('id');
                if ($maxId > 0) {
                    DB::statement("ALTER TABLE `{$table}` AUTO_INCREMENT = " . ($maxId + 1));
                }
            }

            // Tag employees as 'old' or 'new' matching their linked user's source
            if ($table === 'employees') {
                if (! Schema::hasColumn('employees', 'source')) {
                    DB::statement("ALTER TABLE `employees` ADD COLUMN `source` VARCHAR(10) NOT NULL DEFAULT 'new' AFTER `user_id`");
                }
                DB::statement("
                    UPDATE `employees` e
                    LEFT JOIN `users` u ON u.`id` = e.`user_id`
                    SET e.`source` = COALESCE(u.`source`, 'new')
                ");
            }

            $copiedTables++;
        }

        $this->command?->line("  [5/7] Copied {$copiedTables} HR & Accounting tables ({$copiedRows} rows) with remapped IDs");
    }

    /**
     * Upgrade `roles` table and merge ERP roles/permissions/assignments alongside legacy `api` guard RBAC.
     */
    private function upgradeAndMergeRolesAndPermissions(): void
    {
        $existingRoleCols = array_flip(Schema::getColumnListing('roles'));
        if (! isset($existingRoleCols['name_ar'])) {
            DB::statement("ALTER TABLE `roles` ADD COLUMN `name_ar` VARCHAR(191) NULL AFTER `name`");
        }
        if (! isset($existingRoleCols['name_en'])) {
            DB::statement("ALTER TABLE `roles` ADD COLUMN `name_en` VARCHAR(191) NULL AFTER `name_ar`");
        }

        // Upgrade legacy single-column unique indexes (`name`) to standard Spatie composite (`name`, `guard_name`)
        $roleIndexes = collect(DB::select("SHOW INDEX FROM `roles`"))->pluck('Key_name')->unique()->all();
        if (in_array('roles_name_unique', $roleIndexes, true)) {
            DB::statement("ALTER TABLE `roles` DROP INDEX `roles_name_unique`");
        }
        if (! in_array('roles_name_guard_name_unique', $roleIndexes, true)) {
            DB::statement("ALTER TABLE `roles` ADD UNIQUE KEY `roles_name_guard_name_unique` (`name`, `guard_name`)");
        }

        $permIndexes = collect(DB::select("SHOW INDEX FROM `permissions`"))->pluck('Key_name')->unique()->all();
        if (in_array('permissions_name_unique', $permIndexes, true)) {
            DB::statement("ALTER TABLE `permissions` DROP INDEX `permissions_name_unique`");
        }
        if (! in_array('permissions_name_guard_name_unique', $permIndexes, true)) {
            DB::statement("ALTER TABLE `permissions` ADD UNIQUE KEY `permissions_name_guard_name_unique` (`name`, `guard_name`)");
        }

        // 1. Merge roles by (name, guard_name)
        $srcRoles = DB::connection(self::SOURCE_CONN)->table('roles')->orderBy('id')->get();
        foreach ($srcRoles as $r) {
            $existingId = DB::table('roles')
                ->where('name', $r->name)
                ->where('guard_name', $r->guard_name)
                ->value('id');

            if ($existingId) {
                DB::table('roles')->where('id', $existingId)->update([
                    'name_ar' => $r->name_ar,
                    'name_en' => $r->name_en,
                ]);
                $this->roleIdMap[(int) $r->id] = (int) $existingId;
            } else {
                $newId = DB::table('roles')->insertGetId([
                    'name' => $r->name,
                    'name_ar' => $r->name_ar,
                    'name_en' => $r->name_en,
                    'guard_name' => $r->guard_name,
                    'created_at' => $r->created_at ?? now(),
                    'updated_at' => $r->updated_at ?? now(),
                ]);
                $this->roleIdMap[(int) $r->id] = (int) $newId;
            }
        }

        // 2. Merge permissions by (name, guard_name)
        $srcPerms = DB::connection(self::SOURCE_CONN)->table('permissions')->orderBy('id')->get();
        foreach ($srcPerms as $p) {
            $existingId = DB::table('permissions')
                ->where('name', $p->name)
                ->where('guard_name', $p->guard_name)
                ->value('id');

            if ($existingId) {
                $this->permIdMap[(int) $p->id] = (int) $existingId;
            } else {
                $newId = DB::table('permissions')->insertGetId([
                    'name' => $p->name,
                    'guard_name' => $p->guard_name,
                    'created_at' => $p->created_at ?? now(),
                    'updated_at' => $p->updated_at ?? now(),
                ]);
                $this->permIdMap[(int) $p->id] = (int) $newId;
            }
        }

        // 3. Merge role_has_permissions
        $rhpBatch = [];
        foreach (DB::connection(self::SOURCE_CONN)->table('role_has_permissions')->get() as $row) {
            $newPermId = $this->permIdMap[(int) $row->permission_id] ?? null;
            $newRoleId = $this->roleIdMap[(int) $row->role_id] ?? null;
            if ($newPermId && $newRoleId) {
                $rhpBatch[] = ['permission_id' => $newPermId, 'role_id' => $newRoleId];
            }
        }
        foreach (array_chunk($rhpBatch, 500) as $chunk) {
            DB::table('role_has_permissions')->insertOrIgnore($chunk);
        }

        // 4. Merge model_has_roles (remapping User model_id)
        $mhrBatch = [];
        foreach (DB::connection(self::SOURCE_CONN)->table('model_has_roles')->get() as $row) {
            $newRoleId = $this->roleIdMap[(int) $row->role_id] ?? null;
            $newModelId = ($row->model_type === 'App\\Models\\User')
                ? ($this->userIdMap[(int) $row->model_id] ?? null)
                : (int) $row->model_id;
            if ($newRoleId && $newModelId) {
                $mhrBatch[] = [
                    'role_id' => $newRoleId,
                    'model_type' => $row->model_type,
                    'model_id' => $newModelId,
                ];
            }
        }
        foreach (array_chunk($mhrBatch, 500) as $chunk) {
            DB::table('model_has_roles')->insertOrIgnore($chunk);
        }

        // 5. Merge model_has_permissions (remapping User model_id)
        $mhpBatch = [];
        foreach (DB::connection(self::SOURCE_CONN)->table('model_has_permissions')->get() as $row) {
            $newPermId = $this->permIdMap[(int) $row->permission_id] ?? null;
            $newModelId = ($row->model_type === 'App\\Models\\User')
                ? ($this->userIdMap[(int) $row->model_id] ?? null)
                : (int) $row->model_id;
            if ($newPermId && $newModelId) {
                $mhpBatch[] = [
                    'permission_id' => $newPermId,
                    'model_type' => $row->model_type,
                    'model_id' => $newModelId,
                ];
            }
        }
        foreach (array_chunk($mhpBatch, 500) as $chunk) {
            DB::table('model_has_permissions')->insertOrIgnore($chunk);
        }

        $this->command?->line(
            "  [6/7] RBAC merged: " . count($this->roleIdMap) . " roles, " . count($this->permIdMap) .
            " permissions, " . count($rhpBatch) . " role-permissions, " . count($mhrBatch) . " user-roles"
        );
    }

    /**
     * Create live SQL views `nursery_branches` & `nursery_branch_translations` backed by legacy `nurseries`
     * and backfill `name`/`description` columns on `nursery_translations`.
     */
    private function ensureNurseryCompatibilityViews(): void
    {
        $ntCols = array_flip(Schema::getColumnListing('nursery_translations'));
        if (! isset($ntCols['name'])) {
            DB::statement("ALTER TABLE `nursery_translations` ADD COLUMN `name` VARCHAR(191) NULL AFTER `locale`");
        }
        if (! isset($ntCols['description'])) {
            DB::statement("ALTER TABLE `nursery_translations` ADD COLUMN `description` TEXT NULL AFTER `name`");
        }
        DB::statement("UPDATE `nursery_translations` SET `name` = `title` WHERE `name` IS NULL AND `title` IS NOT NULL");
        DB::statement("UPDATE `nursery_translations` SET `description` = `body` WHERE `description` IS NULL AND `body` IS NOT NULL");

        DB::statement("
            CREATE OR REPLACE VIEW `nursery_branches` AS
            SELECT
                `id`,
                `parent_id` AS `nursery_id`,
                `province_id` AS `government_id`,
                `city_id`,
                `user_id` AS `employee_id`,
                NULL AS `image`,
                `latitude` AS `lat`,
                `longitude` AS `lng`,
                `whatsapp_number` AS `whatsapp`,
                `email`,
                IF(`status` = 1, 'active', 'inactive') AS `status`,
                `created_by`,
                `created_at`,
                `updated_at`,
                `deleted_at`
            FROM `nurseries`
            WHERE `parent_id` IS NOT NULL
        ");

        DB::statement("
            CREATE OR REPLACE VIEW `nursery_branch_translations` AS
            SELECT
                nt.`id`,
                nt.`nursery_id` AS `nursery_branch_id`,
                nt.`locale`,
                nt.`title` AS `name`,
                nt.`body` AS `description`,
                NULL AS `address`
            FROM `nursery_translations` nt
            INNER JOIN `nurseries` n ON n.`id` = nt.`nursery_id`
            WHERE n.`parent_id` IS NOT NULL
        ");

        $this->command?->line("  [6.5/7] Created live SQL views `nursery_branches` & `nursery_branch_translations` over legacy `nurseries`");
    }

    /**
     * Copy ERP Laravel UUID notifications into dedicated `erp_notifications` table
     * (leaving legacy `api_astro.notifications` untouched) with remapped `notifiable_id`.
     */
    private function copyErpNotifications(string $sourceDb): void
    {
        if (! Schema::connection(self::SOURCE_CONN)->hasTable('notifications')) {
            return;
        }

        $createRow = DB::connection(self::SOURCE_CONN)->selectOne("SHOW CREATE TABLE `{$sourceDb}`.`notifications`");
        $ddl = preg_replace('/CREATE TABLE\s+`notifications`/i', 'CREATE TABLE `erp_notifications`', $createRow->{'Create Table'}, 1);
        $ddl = preg_replace('/`notifications_([^`]+)`/i', '`erp_notifications_$1`', $ddl);

        DB::statement('DROP TABLE IF EXISTS `erp_notifications`');
        DB::statement($ddl);

        $rows = DB::connection(self::SOURCE_CONN)->table('notifications')->get();
        $copied = 0;
        $batch = [];

        foreach ($rows as $row) {
            $arr = (array) $row;
            if (($arr['notifiable_type'] ?? '') === 'App\\Models\\User' && isset($arr['notifiable_id'])) {
                $mappedId = $this->userIdMap[(int) $arr['notifiable_id']] ?? null;
                if ($mappedId === null) {
                    continue;
                }
                $arr['notifiable_id'] = $mappedId;
            }
            $batch[] = $arr;
            if (count($batch) >= 500) {
                DB::table('erp_notifications')->insert($batch);
                $copied += count($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            DB::table('erp_notifications')->insert($batch);
            $copied += count($batch);
        }

        $this->command?->line("  [6.7/7] Copied {$copied} ERP notifications into `erp_notifications` (legacy `notifications` untouched)");

        if (Schema::connection(self::SOURCE_CONN)->hasTable('notification_translations')) {
            $ntCreate = DB::connection(self::SOURCE_CONN)->selectOne("SHOW CREATE TABLE `{$sourceDb}`.`notification_translations`");
            $ntDdl = preg_replace('/CREATE TABLE\s+`notification_translations`/i', 'CREATE TABLE `erp_notification_translations`', $ntCreate->{'Create Table'}, 1);
            $ntDdl = preg_replace('/,\s*CONSTRAINT\s+`[^`]+`\s+FOREIGN KEY\s*\([^)]+\)\s*REFERENCES\s+`[^`]+`\s*\([^)]+\)(?:\s+ON\s+(?:DELETE|UPDATE)\s+(?:CASCADE|SET NULL|RESTRICT|NO ACTION))*/i', '', $ntDdl);
            $ntDdl = preg_replace('/`notification_translations_([^`]+)`/i', '`erp_notification_translations_$1`', $ntDdl);
            if (preg_match('/PRIMARY KEY\s*\(`id`\)/i', $ntDdl) && ! preg_match('/`id`\s+[^\n,]*AUTO_INCREMENT/i', $ntDdl)) {
                $ntDdl = preg_replace('/(`id`\s+(?:big|medium|small|tiny)?int(?:\(\d+\))?(?:\s+unsigned)?\s+NOT NULL)(?!\s+AUTO_INCREMENT)/i', '$1 AUTO_INCREMENT', $ntDdl, 1);
            }
            DB::statement('DROP TABLE IF EXISTS `erp_notification_translations`');
            DB::statement($ntDdl);
            $ntRows = DB::connection(self::SOURCE_CONN)->table('notification_translations')->get();
            foreach ($ntRows->chunk(500) as $chunk) {
                DB::table('erp_notification_translations')->insert($chunk->map(fn($r) => (array) $r)->all());
            }
        }
    }

    /**
     * Ensure required Laravel 12 ERP infrastructure & supporting module tables exist on the target DB.
     */
    private function ensureLaravelInfraTables(string $sourceDb): void
    {
        $infraTables = [
            'cache',
            'cache_locks',
            'sessions',
            'job_batches',
            'password_reset_tokens',
            'user_login_logs',
            'activity_log',
            'audit_log_settings',
            'ai_providers',
            'ai_tasks',
            'ai_task_providers',
            'ai_usage_logs',
            'banks',
            'bank_translations',
            'employee_allowances',
            'employee_notification_preferences',
            'general_settings',
            'general_setting_translations',
            'notification_batches',
            'nursery_branch_work_days',
            'nursery_work_days',
            'push_subscriptions',
            'settings_email_templates',
            'settings_notification_templates',
            'settings_notification_template_translations',
            'settings_print_templates',
        ];

        $copyDataTables = [
            'audit_log_settings',
            'ai_providers',
            'ai_tasks',
            'ai_task_providers',
            'banks',
            'bank_translations',
            'employee_allowances',
            'general_settings',
            'general_setting_translations',
            'settings_email_templates',
            'settings_notification_templates',
            'settings_notification_template_translations',
            'settings_print_templates',
        ];

        $created = [];

        foreach ($infraTables as $table) {
            if (! Schema::hasTable($table)) {
                if (Schema::connection(self::SOURCE_CONN)->hasTable($table)) {
                    $createRow = DB::connection(self::SOURCE_CONN)->selectOne("SHOW CREATE TABLE `{$sourceDb}`.`{$table}`");
                    $ddl = $createRow->{'Create Table'};
                    $ddl = preg_replace('/,\s*CONSTRAINT\s+`[^`]+`\s+FOREIGN KEY\s*\([^)]+\)\s*REFERENCES\s+`[^`]+`\s*\([^)]+\)(?:\s+ON\s+(?:DELETE|UPDATE)\s+(?:CASCADE|SET NULL|RESTRICT|NO ACTION))*/i', '', $ddl);
                    if (preg_match('/PRIMARY KEY\s*\(`id`\)/i', $ddl) && ! preg_match('/`id`\s+[^\n,]*AUTO_INCREMENT/i', $ddl)) {
                        $ddl = preg_replace('/(`id`\s+(?:big|medium|small|tiny)?int(?:\(\d+\))?(?:\s+unsigned)?\s+NOT NULL)(?!\s+AUTO_INCREMENT)/i', '$1 AUTO_INCREMENT', $ddl, 1);
                    }
                    DB::statement($ddl);
                    $created[] = $table;

                    if (in_array($table, $copyDataTables, true)) {
                        $rows = DB::connection(self::SOURCE_CONN)->table($table)->get();
                        if ($rows->isNotEmpty()) {
                            foreach ($rows->chunk(500) as $chunk) {
                                DB::table($table)->insert($chunk->map(fn($r) => (array) $r)->all());
                            }
                            if (Schema::hasColumn($table, 'id')) {
                                $maxId = (int) DB::table($table)->max('id');
                                if ($maxId > 0) {
                                    DB::statement("ALTER TABLE `{$table}` AUTO_INCREMENT = " . ($maxId + 1));
                                }
                            }
                        }
                    }
                }
            }
        }

        if (Schema::hasTable('user_login_logs')) {
            DB::statement("ALTER TABLE `user_login_logs` MODIFY `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT");
        }

        $this->command?->line("  [7/7] Ensured Laravel infra & supporting tables" . ($created ? ' (created: ' . count($created) . ')' : ' (all present)'));
    }
}
