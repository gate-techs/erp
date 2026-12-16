<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_deferred_revenue_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('deferred_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('revenue_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained('accounting_cost_centers')->nullOnDelete();
            $table->unsignedTinyInteger('recognition_month')->default(9);
            $table->unsignedTinyInteger('recognition_day')->default(1);
            $table->string('recognition_method', 30)->default('lump_sum'); // lump_sum | monthly
            $table->unsignedTinyInteger('installment_months')->default(1);
            $table->string('execution_mode', 30)->default('draft'); // draft | auto_post
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamp('last_recognized_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['entity_id', 'is_active'], 'adr_rules_entity_active_idx');
            $table->index(['recognition_month', 'recognition_day'], 'adr_rules_schedule_idx');
        });

        Schema::create('accounting_deferred_revenue_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->constrained('accounting_deferred_revenue_rules')->cascadeOnDelete();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('period_key', 32);
            $table->date('recognition_date');
            $table->unsignedSmallInteger('installment_index')->default(1);
            $table->unsignedSmallInteger('total_installments')->default(1);
            $table->decimal('deferred_balance_before', 18, 4)->default(0);
            $table->decimal('recognized_amount', 18, 4)->default(0);
            $table->string('status', 20)->default('draft'); // draft | posted | skipped | failed
            $table->string('trigger_source', 20)->default('manual'); // manual | scheduled
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('executed_by')->nullable();
            $table->timestamps();

            $table->unique(['rule_id', 'period_key'], 'adr_runs_rule_period_unique');
            $table->index(['entity_id', 'recognition_date'], 'adr_runs_entity_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_deferred_revenue_runs');
        Schema::dropIfExists('accounting_deferred_revenue_rules');
    }
};
