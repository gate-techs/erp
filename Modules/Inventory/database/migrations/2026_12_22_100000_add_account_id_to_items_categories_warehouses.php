<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Default posting account per item / item category / warehouse, used to pre-fill the
 * account of each purchase-invoice line (the user can still change it on the invoice).
 *
 * Resolution order on a line: manual choice → item → category → warehouse → posting rule.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['items', 'item_categories', 'warehouses'] as $table) {
            if (! Schema::hasColumn($table, 'account_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->unsignedBigInteger('account_id')->nullable()->after('id')->index();
                });
            }
        }

        $this->backfillWarehouses();
        $this->backfillItemsFromHistory();
    }

    public function down(): void
    {
        foreach (['items', 'item_categories', 'warehouses'] as $table) {
            if (Schema::hasColumn($table, 'account_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('account_id'));
            }
        }
    }

    /**
     * Warehouses → their inventory account, as the old system posted them.
     */
    protected function backfillWarehouses(): void
    {
        $map = [
            'WH-OUJ-PUR' => '1114141005', // المخزون الرئيسي للمشتريات
            'WH-OUJ-UNI' => '1114111001', // مخزون الملابس
        ];

        foreach ($map as $warehouseCode => $accountCode) {
            $warehouse = DB::table('warehouses')->where('code', $warehouseCode)->whereNull('account_id')->first();
            if (! $warehouse) {
                continue;
            }
            $accountId = DB::table('accounts')->where('code', $accountCode)
                ->when($warehouse->entity_id, fn ($q) => $q->where('entity_id', $warehouse->entity_id))
                ->value('id');
            if ($accountId) {
                DB::table('warehouses')->where('id', $warehouse->id)->update(['account_id' => $accountId]);
            }
        }
    }

    /**
     * Items bought as fixed assets / direct expenses keep the account they were last posted to.
     * Inventory accounts (1114…) are left to the warehouse, which is what varies by branch.
     */
    protected function backfillItemsFromHistory(): void
    {
        if (! Schema::hasTable('inventory_purchase_invoice_items')) {
            return;
        }

        $rows = DB::table('inventory_purchase_invoice_items as l')
            ->join('accounts as a', 'a.id', '=', 'l.expense_account_id')
            ->whereNotNull('l.item_id')
            ->where('a.code', 'not like', '1114%')
            ->orderBy('l.id')
            ->get(['l.item_id', 'l.expense_account_id']);

        $latest = [];
        foreach ($rows as $row) {
            $latest[$row->item_id] = $row->expense_account_id; // later lines win
        }

        foreach ($latest as $itemId => $accountId) {
            DB::table('items')->where('id', $itemId)->whereNull('account_id')->update(['account_id' => $accountId]);
        }
    }
};
