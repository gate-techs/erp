<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventory_purchase_invoices')) {
            return;
        }

        Schema::table('inventory_purchase_invoices', function (Blueprint $table) {
            $table->dropForeign('inv_pi_sup_fk');
        });

        Schema::table('inventory_purchase_invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('supplier_id')->nullable()->change();
        });

        Schema::table('inventory_purchase_invoices', function (Blueprint $table) {
            $table->foreign('supplier_id', 'inv_pi_sup_fk')
                ->references('id')
                ->on('inventory_suppliers')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('inventory_purchase_invoices')) {
            return;
        }

        Schema::table('inventory_purchase_invoices', function (Blueprint $table) {
            $table->dropForeign('inv_pi_sup_fk');
        });

        Schema::table('inventory_purchase_invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('supplier_id')->nullable(false)->change();
        });

        Schema::table('inventory_purchase_invoices', function (Blueprint $table) {
            $table->foreign('supplier_id', 'inv_pi_sup_fk')
                ->references('id')
                ->on('inventory_suppliers')
                ->restrictOnDelete();
        });
    }
};
