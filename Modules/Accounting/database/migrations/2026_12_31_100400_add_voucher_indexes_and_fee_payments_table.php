<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The voucher screens list and add up the entries of one type or of one journal
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->index(['entry_type', 'entity_id', 'entry_date'], 'journal_entries_voucher_index');
            $table->index('reference', 'journal_entries_reference_index');
        });

        // The installments each receipt voucher paid, with what makes them due again when it is reversed
        Schema::create('accounting_voucher_fee_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained('journal_entries', 'id', 'avfp_entry_fk')->cascadeOnDelete();
            $table->unsignedBigInteger('fee_payment_id')->index('avfp_payment_index');
            // The installment this part was cut from
            $table->unsignedBigInteger('split_from_id')->nullable();
            $table->date('due_date')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('payment_status')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_voucher_fee_payments');
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropIndex('journal_entries_voucher_index');
            $table->dropIndex('journal_entries_reference_index');
        });
    }
};
