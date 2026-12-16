<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recurring journal entries: rent, subscriptions, monthly accruals.
 *
 * Each row is a template that generates one entry per period. The accounts can
 * come from a routing rule (rule_key) or from the row itself, so nothing is
 * hardcoded. A period is generated once: journal_entries.source_reference
 * carries RECUR-<id>-<YYYY-MM> and has a unique index.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('accounting_recurring_entries')) {
            return;
        }

        Schema::create('accounting_recurring_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities', 'id', 're_entity_fk')->cascadeOnDelete();
            $table->string('name');
            $table->string('narration')->nullable();
            $table->string('rule_key', 60)->nullable();
            $table->foreignId('debit_account_id')->nullable()->constrained('accounts', 'id', 're_debit_fk')->nullOnDelete();
            $table->foreignId('credit_account_id')->nullable()->constrained('accounts', 'id', 're_credit_fk')->nullOnDelete();
            $table->foreignId('journal_id')->nullable()->constrained('journals', 'id', 're_journal_fk')->nullOnDelete();
            $table->decimal('amount', 15, 4)->default(0);
            $table->string('currency', 3)->nullable();
            $table->string('frequency', 20)->default('monthly');
            $table->unsignedTinyInteger('day_of_month')->default(1);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->date('next_run_date')->nullable();
            $table->dateTime('last_run_at')->nullable();
            $table->boolean('auto_post')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['entity_id', 'is_active', 'next_run_date'], 're_entity_active_next_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_recurring_entries');
    }
};
