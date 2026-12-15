<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_payrolls', function (Blueprint $table) {
            if (! Schema::hasColumn('hr_payrolls', 'accounting_approved_by')) {
                $table->unsignedBigInteger('accounting_approved_by')->nullable()->after('approved_at');
            }
            if (! Schema::hasColumn('hr_payrolls', 'accounting_approved_at')) {
                $table->timestamp('accounting_approved_at')->nullable()->after('accounting_approved_by');
            }
            if (! Schema::hasColumn('hr_payrolls', 'accrual_journal_entry_id')) {
                $table->unsignedBigInteger('accrual_journal_entry_id')->nullable()->after('accounting_approved_at');
            }
            if (! Schema::hasColumn('hr_payrolls', 'payment_journal_entry_id')) {
                $table->unsignedBigInteger('payment_journal_entry_id')->nullable()->after('paid_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hr_payrolls', function (Blueprint $table) {
            $table->dropColumn([
                'accounting_approved_by',
                'accounting_approved_at',
                'accrual_journal_entry_id',
                'payment_journal_entry_id',
            ]);
        });
    }
};
