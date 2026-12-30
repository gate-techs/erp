<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Accounting\Services\AssetCategoryService;

/**
 * A purchase invoice is saved as a draft and posted later; an item can be a fixed asset that the
 * posted invoice adds to the asset register.
 */
return new class extends Migration
{
    //--------------------------------------------------
    public function up(): void
    {
        Schema::table('inventory_purchase_invoices', function (Blueprint $table) {
            // Every invoice saved before this change, or imported, is already posted
            $table->string('status', 20)->default('posted')->after('invoice_number')->index();
            $table->foreignId('credit_account_id')->nullable()->after('payment_type')
                ->constrained('accounts', 'id', 'ipi_credit_acc_fk')->nullOnDelete();
        });

        Schema::table('items', function (Blueprint $table) {
            $table->boolean('is_fixed_asset')->default(false)->after('status');
            $table->boolean('auto_create_asset')->default(false)->after('is_fixed_asset');
            $table->boolean('is_grouped_asset')->default(false)->after('auto_create_asset');
            $table->foreignId('asset_category_id')->nullable()->after('is_grouped_asset')
                ->constrained('accounting_asset_categories', 'id', 'items_asset_category_fk')->restrictOnDelete();
        });

        app(AssetCategoryService::class)->fillFromRegister();
    }

    //--------------------------------------------------
    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropForeign('items_asset_category_fk');
            $table->dropColumn(['is_fixed_asset', 'auto_create_asset', 'is_grouped_asset', 'asset_category_id']);
        });
        Schema::table('inventory_purchase_invoices', function (Blueprint $table) {
            $table->dropForeign('ipi_credit_acc_fk');
            $table->dropColumn(['status', 'credit_account_id']);
        });
    }
};
