<?php

namespace Modules\Accounting\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * يفرّغ كل بيانات المحاسبة (الحسابات، القيود، الدفاتر، مراكز التكلفة ...)
 * ويُبقي جدول entities كما هو (الكيان ENT-0001 وربطه بالحضانة).
 *
 * تشغيل يدوي فقط (غير مضاف إلى AccountingDatabaseSeeder / DatabaseSeeder):
 *   php artisan db:seed --class="Modules\Accounting\Database\Seeders\AccountingResetSeeder"
 */
class AccountingResetSeeder extends Seeder
{
    /** من الأبناء إلى الآباء. */
    private const TABLES = [
        'accounting_payment_matchings',
        'bank_reconciliation_items',
        'bank_reconciliations',
        'journal_entry_lines',
        'journal_entries',
        'cash_account_translations',
        'cash_accounts',
        'journal_translations',
        'journals',
        'accounting_cost_center_translations',
        'accounting_cost_centers',
        'account_translations',
        'accounts',
        'accounting_lock_exceptions',
        'accounting_lock_dates',
        'fiscal_year_translations',
        'fiscal_years',
    ];

    /** أعمدة خارجية (بدون FK) تشير لقيود محاسبية. */
    private const EXTERNAL_REFS = [
        'hr_payrolls' => ['accrual_journal_entry_id', 'payment_journal_entry_id'],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('Refusing to run in production.');
            return;
        }

        $db = DB::getDatabaseName();
        $this->command?->warn("This will DELETE ALL accounting data in database [{$db}] (entities table is kept).");

        if ($this->command && ! $this->command->confirm('Continue?', false)) {
            $this->command->info('Aborted. Nothing was changed.');
            return;
        }

        Schema::disableForeignKeyConstraints();

        try {
            foreach (self::TABLES as $table) {
                if (! Schema::hasTable($table)) {
                    $this->command?->line(" - {$table}: skipped (table not found)");
                    continue;
                }

                $before = DB::table($table)->count();
                DB::table($table)->truncate();
                $this->command?->line(" - {$table}: {$before} rows removed");
            }

            foreach (self::EXTERNAL_REFS as $table => $columns) {
                if (! Schema::hasTable($table)) {
                    continue;
                }

                $existing = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($table, $c)));
                if ($existing) {
                    DB::table($table)->update(array_fill_keys($existing, null));
                    $this->command?->line(" - {$table}: cleared " . implode(', ', $existing));
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->command?->info('Accounting data cleared. Entities kept.');
    }
}
