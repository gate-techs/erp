<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('asset_code', 60);
            $table->string('name');
            $table->string('serial_number', 120)->nullable();
            $table->foreignId('cost_center_id')->nullable()->constrained('accounting_cost_centers')->nullOnDelete();

            $table->foreignId('asset_account_id')->constrained('accounts', 'id', 'afa_asset_acc_fk')->restrictOnDelete();
            $table->foreignId('accumulated_depreciation_account_id')->constrained('accounts', 'id', 'afa_accum_acc_fk')->restrictOnDelete();
            $table->foreignId('depreciation_expense_account_id')->constrained('accounts', 'id', 'afa_exp_acc_fk')->restrictOnDelete();
            $table->foreignId('journal_id')->nullable()->constrained('journals', 'id', 'afa_journal_fk')->nullOnDelete();

            $table->string('acquisition_type', 20)->default('purchase'); // purchase | opening
            $table->foreignId('payment_account_id')->nullable()->constrained('accounts', 'id', 'afa_pay_acc_fk')->nullOnDelete();
            $table->foreignId('acquisition_journal_entry_id')->nullable()->constrained('journal_entries', 'id', 'afa_acq_je_fk')->nullOnDelete();

            $table->date('purchase_date');
            $table->date('depreciation_start_date');
            $table->decimal('purchase_cost', 18, 4);
            $table->decimal('salvage_value', 18, 4)->default(0);
            $table->decimal('opening_accumulated_depreciation', 18, 4)->default(0);
            $table->decimal('accumulated_depreciation', 18, 4)->default(0);
            $table->unsignedSmallInteger('useful_life_months')->default(60);

            $table->string('execution_mode', 30)->default('draft'); // draft | auto_post
            $table->string('status', 30)->default('active'); // active | paused | fully_depreciated | disposed

            $table->date('disposal_date')->nullable();
            $table->decimal('disposal_amount', 18, 4)->nullable();
            $table->foreignId('disposal_journal_entry_id')->nullable()->constrained('journal_entries', 'id', 'afa_disp_je_fk')->nullOnDelete();
            $table->text('disposal_notes')->nullable();

            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['entity_id', 'asset_code'], 'afa_entity_code_unique');
            $table->index(['entity_id', 'status'], 'afa_entity_status_idx');
        });

        Schema::create('accounting_fixed_asset_depreciations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixed_asset_id')->constrained('accounting_fixed_assets', 'id', 'afad_asset_fk')->cascadeOnDelete();
            $table->foreignId('entity_id')->constrained('entities', 'id', 'afad_entity_fk')->cascadeOnDelete();
            $table->unsignedSmallInteger('period_number');
            $table->date('depreciation_date');
            $table->string('period_key', 16); // YYYY-MM
            $table->decimal('amount', 18, 4);
            $table->decimal('accumulated_after', 18, 4);
            $table->decimal('net_book_value_after', 18, 4);
            $table->string('status', 20)->default('pending'); // pending | draft | posted | cancelled
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['entity_id', 'status', 'depreciation_date'], 'afad_due_lookup_idx');
            $table->index(['fixed_asset_id', 'period_number'], 'afad_asset_period_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_fixed_asset_depreciations');
        Schema::dropIfExists('accounting_fixed_assets');
    }
};
