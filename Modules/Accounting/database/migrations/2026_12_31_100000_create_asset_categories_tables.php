<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asset categories: the useful life and the accounts of an asset that a purchase invoice creates.
 * The categories are shared by the entities; each entity has its own accounts for them.
 */
return new class extends Migration
{
    //--------------------------------------------------
    public function up(): void
    {
        Schema::create('accounting_asset_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar', 150);
            $table->string('name_en', 150);
            $table->unsignedSmallInteger('useful_life_months');
            $table->timestamps();
        });

        Schema::create('accounting_asset_category_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_category_id')->constrained('accounting_asset_categories', 'id', 'aaca_category_fk')->cascadeOnDelete();
            $table->foreignId('entity_id')->constrained('entities', 'id', 'aaca_entity_fk')->cascadeOnDelete();
            $table->foreignId('asset_account_id')->constrained('accounts', 'id', 'aaca_asset_acc_fk')->cascadeOnDelete();
            $table->foreignId('accumulated_depreciation_account_id')->constrained('accounts', 'id', 'aaca_accum_acc_fk')->cascadeOnDelete();
            $table->foreignId('depreciation_expense_account_id')->constrained('accounts', 'id', 'aaca_exp_acc_fk')->cascadeOnDelete();
            $table->foreignId('journal_id')->nullable()->constrained('journals', 'id', 'aaca_journal_fk')->nullOnDelete();
            $table->timestamps();

            $table->unique(['asset_category_id', 'entity_id'], 'aaca_category_entity_unique');
        });

        Schema::table('accounting_fixed_assets', function (Blueprint $table) {
            $table->foreignId('asset_category_id')->nullable()->after('name')
                ->constrained('accounting_asset_categories', 'id', 'afa_category_fk')->restrictOnDelete();
            // More than one only for a grouped asset
            $table->decimal('quantity', 12, 3)->default(1)->after('serial_number');
            $table->foreignId('purchase_invoice_item_id')->nullable()->after('acquisition_journal_entry_id')
                ->constrained('inventory_purchase_invoice_items', 'id', 'afa_invoice_item_fk')->nullOnDelete();
        });
    }

    //--------------------------------------------------
    public function down(): void
    {
        Schema::table('accounting_fixed_assets', function (Blueprint $table) {
            $table->dropForeign('afa_category_fk');
            $table->dropForeign('afa_invoice_item_fk');
            $table->dropColumn(['asset_category_id', 'quantity', 'purchase_invoice_item_id']);
        });
        Schema::dropIfExists('accounting_asset_category_accounts');
        Schema::dropIfExists('accounting_asset_categories');
    }
};
