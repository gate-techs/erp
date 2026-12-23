<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('accounting_prepaid_schedules')) {
            Schema::create('accounting_prepaid_schedules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('entity_id')->index();
                $table->string('name', 191);
                $table->unsignedBigInteger('prepaid_account_id');
                $table->unsignedBigInteger('expense_account_id');
                $table->unsignedBigInteger('journal_id');
                $table->unsignedBigInteger('cost_center_id')->nullable();
                $table->unsignedBigInteger('source_journal_entry_id')->nullable()->index('prepaid_sched_source_entry_index');
                $table->decimal('total_amount', 18, 4);
                $table->date('start_date');
                $table->date('end_date');
                $table->unsignedSmallInteger('months');
                $table->string('status', 20)->default('active')->index(); // active | completed | closed
                $table->date('closed_at')->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('accounting_prepaid_schedule_lines')) {
            Schema::create('accounting_prepaid_schedule_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('schedule_id');
                $table->unsignedSmallInteger('seq');
                $table->date('period_date');
                $table->decimal('amount', 18, 4);
                $table->unsignedBigInteger('journal_entry_id')->nullable()->index('prepaid_lines_entry_index');
                $table->timestamp('posted_at')->nullable();
                $table->timestamps();

                $table->unique(['schedule_id', 'seq'], 'prepaid_lines_schedule_seq_unique');
                $table->index(['period_date', 'journal_entry_id'], 'prepaid_lines_period_entry_index');
                $table->foreign('schedule_id', 'prepaid_lines_schedule_fk')->references('id')->on('accounting_prepaid_schedules')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_prepaid_schedule_lines');
        Schema::dropIfExists('accounting_prepaid_schedules');
    }
};
