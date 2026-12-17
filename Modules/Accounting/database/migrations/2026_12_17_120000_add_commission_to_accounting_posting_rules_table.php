<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_posting_rules', function (Blueprint $table) {
            if (!Schema::hasColumn('accounting_posting_rules', 'commission_account_id')) {
                $table->foreignId('commission_account_id')
                    ->nullable()
                    ->after('credit_account_id')
                    ->constrained('accounts', 'id', 'apr_commission_fk')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('accounting_posting_rules', 'commission_type')) {
                $table->string('commission_type', 20)
                    ->default('none')
                    ->after('commission_account_id'); // none, fixed, percentage
            }

            if (!Schema::hasColumn('accounting_posting_rules', 'commission_value')) {
                $table->decimal('commission_value', 12, 4)
                    ->default(0)
                    ->after('commission_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('accounting_posting_rules', function (Blueprint $table) {
            if (Schema::hasColumn('accounting_posting_rules', 'commission_account_id')) {
                $table->dropForeign('apr_commission_fk');
                $table->dropColumn('commission_account_id');
            }

            if (Schema::hasColumn('accounting_posting_rules', 'commission_type')) {
                $table->dropColumn('commission_type');
            }

            if (Schema::hasColumn('accounting_posting_rules', 'commission_value')) {
                $table->dropColumn('commission_value');
            }
        });
    }
};
