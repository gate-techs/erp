<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities', 'id', 'inv_sup_entity_fk')->cascadeOnDelete();
            $table->string('code', 60);
            $table->string('name');
            $table->string('phone', 50)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('tax_number', 80)->nullable();
            $table->string('address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['entity_id', 'code'], 'inv_sup_entity_code_uq');
            $table->index(['entity_id', 'is_active'], 'inv_sup_entity_active_idx');
        });

        Schema::create('inventory_purchase_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities', 'id', 'inv_pi_entity_fk')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('inventory_suppliers', 'id', 'inv_pi_sup_fk')->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses', 'id', 'inv_pi_wh_fk')->nullOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained('accounting_cost_centers', 'id', 'inv_pi_cc_fk')->nullOnDelete();

            $table->string('invoice_number', 60);
            $table->string('supplier_invoice_number', 100)->nullable();
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->string('payment_type', 20)->default('credit'); // credit | cash

            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('discount_amount', 18, 4)->default(0);
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->decimal('paid_amount', 18, 4)->default(0);
            $table->string('payment_status', 20)->default('unpaid'); // unpaid | partial | paid

            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries', 'id', 'inv_pi_je_fk')->nullOnDelete();
            $table->foreignId('discount_journal_entry_id')->nullable()->constrained('journal_entries', 'id', 'inv_pi_dje_fk')->nullOnDelete();

            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['entity_id', 'invoice_number'], 'inv_pi_entity_num_uq');
            $table->index(['entity_id', 'payment_status'], 'inv_pi_entity_status_idx');
            $table->index(['supplier_id', 'invoice_date'], 'inv_pi_sup_date_idx');
        });

        Schema::create('inventory_purchase_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained('inventory_purchase_invoices', 'id', 'inv_pii_pi_fk')->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('items', 'id', 'inv_pii_item_fk')->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses', 'id', 'inv_pii_wh_fk')->nullOnDelete();
            $table->foreignId('expense_account_id')->nullable()->constrained('accounts', 'id', 'inv_pii_exp_fk')->nullOnDelete();
            $table->string('description')->nullable();
            $table->decimal('quantity', 18, 4)->default(1);
            $table->decimal('unit_price', 18, 4)->default(0);
            $table->decimal('line_total', 18, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('inventory_purchase_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained('inventory_purchase_invoices', 'id', 'inv_pp_pi_fk')->cascadeOnDelete();
            $table->foreignId('entity_id')->constrained('entities', 'id', 'inv_pp_entity_fk')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('inventory_suppliers', 'id', 'inv_pp_sup_fk')->restrictOnDelete();
            $table->date('payment_date');
            $table->decimal('amount', 18, 4);
            $table->foreignId('payment_account_id')->nullable()->constrained('accounts', 'id', 'inv_pp_acc_fk')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries', 'id', 'inv_pp_je_fk')->nullOnDelete();
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_purchase_payments');
        Schema::dropIfExists('inventory_purchase_invoice_items');
        Schema::dropIfExists('inventory_purchase_invoices');
        Schema::dropIfExists('inventory_suppliers');
    }
};
