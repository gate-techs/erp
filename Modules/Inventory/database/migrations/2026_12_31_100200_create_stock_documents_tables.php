<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->unique()->constrained('entities')->cascadeOnDelete();
            $table->string('cost_method', 20)->default('average');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_issue_reasons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('name_ar', 150);
            $table->string('name_en', 150)->nullable();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // The expense account of what is issued from each item category
        Schema::create('inventory_category_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->foreignId('item_category_id')->constrained('item_categories')->cascadeOnDelete();
            $table->foreignId('expense_account_id')->constrained('accounts')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['entity_id', 'item_category_id'], 'category_accounts_unique');
        });

        // Issue, transfer, count and opening count
        Schema::create('inventory_stock_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('number', 60);
            $table->string('status', 20)->default('draft');
            $table->date('document_date');
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('to_warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained('accounting_cost_centers')->nullOnDelete();
            $table->foreignId('issue_reason_id')->nullable()->constrained('inventory_issue_reasons')->restrictOnDelete();
            $table->string('recipient', 150)->nullable();
            $table->boolean('makes_entry')->default(true);
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->unique(['entity_id', 'number'], 'stock_documents_number_unique');
            $table->index(['type', 'status', 'document_date'], 'stock_documents_list_index');
        });

        Schema::create('inventory_stock_document_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_document_id')->constrained('inventory_stock_documents')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('expense_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            // Issue and transfer: what moves. Counts: the counted quantity less the recorded one.
            $table->decimal('quantity', 15, 4)->nullable();
            $table->decimal('system_quantity', 15, 4)->nullable();
            $table->decimal('counted_quantity', 15, 4)->nullable();
            $table->decimal('unit_cost', 18, 4)->nullable();
            $table->decimal('amount', 18, 4)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        // Every quantity that entered or left a warehouse, with its cost
        Schema::create('inventory_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained('accounting_cost_centers')->nullOnDelete();
            $table->date('movement_date');
            $table->decimal('quantity', 15, 4);
            $table->decimal('amount', 18, 4)->default(0);
            $table->foreignId('purchase_invoice_item_id')->nullable()->constrained('inventory_purchase_invoice_items')->cascadeOnDelete();
            $table->foreignId('stock_document_line_id')->nullable()->constrained('inventory_stock_document_lines')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['item_id', 'warehouse_id', 'movement_date'], 'stock_movements_card_index');
        });

        Schema::table('item_stock', function (Blueprint $table) {
            // [[quantity, amount], …] oldest first: what the stock on hand cost
            $table->json('cost_layers')->nullable()->after('quantity');
        });

        // The branch of what enters or leaves it
        Schema::table('warehouses', function (Blueprint $table) {
            $table->foreignId('cost_center_id')->nullable()->after('branch_id')->constrained('accounting_cost_centers')->nullOnDelete();
        });

        $this->fillWarehouses();
    }

    public function down(): void
    {
        Schema::table('warehouses', fn (Blueprint $table) => $table->dropConstrainedForeignId('cost_center_id'));
        Schema::table('item_stock', fn (Blueprint $table) => $table->dropColumn('cost_layers'));
        Schema::dropIfExists('inventory_stock_movements');
        Schema::dropIfExists('inventory_stock_document_lines');
        Schema::dropIfExists('inventory_stock_documents');
        Schema::dropIfExists('inventory_category_accounts');
        Schema::dropIfExists('inventory_issue_reasons');
        Schema::dropIfExists('inventory_settings');
    }

    /** The cost center of a branch has the name of the branch. */
    private function fillWarehouses(): void
    {
        $plain = fn (?string $name) => preg_replace(['/^\s*فرع\s+/u', '/[أإآ]/u', '/ة/u', '/\s+/u'], ['', 'ا', 'ه', ''], (string) $name);
        $costCenters = DB::table('accounting_cost_centers as center')
            ->join('accounting_cost_center_translations as name', 'name.cost_center_id', '=', 'center.id')
            ->whereNull('center.deleted_at')
            ->where('name.locale', 'ar')
            ->get(['center.id', 'center.entity_id', 'name.name'])
            ->mapWithKeys(fn ($center) => ["{$center->entity_id}|{$plain($center->name)}" => $center->id]);
        $warehouses = DB::table('warehouses')
            ->join('nursery_branch_translations as branch', 'branch.nursery_branch_id', '=', 'warehouses.branch_id')
            ->where('branch.locale', 'ar')
            ->get(['warehouses.id', 'warehouses.entity_id', 'branch.name']);

        foreach ($warehouses as $warehouse) {
            DB::table('warehouses')->where('id', $warehouse->id)
                ->update(['cost_center_id' => $costCenters["{$warehouse->entity_id}|{$plain($warehouse->name)}"] ?? null]);
        }
    }
};
