<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_sales_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->restrictOnDelete();
            $table->string('invoice_number', 60);
            $table->string('status', 20)->default('draft');
            $table->date('invoice_date');
            $table->string('customer_name', 191);
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained('accounting_cost_centers')->nullOnDelete();
            // Negative for a return of the old books
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->decimal('cost_amount', 18, 4)->default(0);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->unique(['entity_id', 'invoice_number'], 'sales_invoices_number_unique');
            $table->index(['entity_id', 'invoice_date', 'status'], 'sales_invoices_list_index');
            $table->index('customer_name');
        });

        // The old books have the income account of a line, not its item
        Schema::create('inventory_sales_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_invoice_id')->constrained('inventory_sales_invoices')->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('items')->restrictOnDelete();
            $table->string('description', 255)->nullable();
            $table->foreignId('income_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->decimal('quantity', 18, 4)->default(1);
            $table->decimal('unit_price', 18, 4)->default(0);
            $table->decimal('line_total', 18, 4)->default(0);
            $table->decimal('cost_amount', 18, 4)->default(0);
            $table->timestamps();
        });

        // What each receipt paid of an invoice
        Schema::create('inventory_sales_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_invoice_id')->constrained('inventory_sales_invoices')->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->cascadeOnDelete();
            $table->decimal('amount', 18, 4);
            $table->timestamps();

            $table->unique(['sales_invoice_id', 'journal_entry_id'], 'sales_receipts_unique');
        });

        Schema::table('inventory_stock_movements', function (Blueprint $table) {
            $table->foreignId('sales_invoice_item_id')->nullable()->after('stock_document_line_id')
                ->constrained('inventory_sales_invoice_items')->cascadeOnDelete();
        });

        Schema::table('inventory_category_accounts', function (Blueprint $table) {
            $table->unsignedBigInteger('expense_account_id')->nullable()->change();
            $table->foreignId('income_account_id')->nullable()->after('expense_account_id')->constrained('accounts')->nullOnDelete();
            $table->foreignId('cost_account_id')->nullable()->after('income_account_id')->constrained('accounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_category_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('income_account_id');
            $table->dropConstrainedForeignId('cost_account_id');
        });
        Schema::table('inventory_stock_movements', fn (Blueprint $table) => $table->dropConstrainedForeignId('sales_invoice_item_id'));
        Schema::dropIfExists('inventory_sales_receipts');
        Schema::dropIfExists('inventory_sales_invoice_items');
        Schema::dropIfExists('inventory_sales_invoices');
    }
};
