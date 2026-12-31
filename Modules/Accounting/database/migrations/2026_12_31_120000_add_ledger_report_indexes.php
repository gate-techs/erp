<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ledger reports add up every line up to a date. With these indexes they read the
 * dates and amounts from the index, without opening each entry and line.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->index(['status', 'deleted_at', 'entry_date'], 'journal_entries_ledger_index');
        });

        Schema::table('journal_entry_lines', function (Blueprint $table) {
            $table->index(
                ['journal_entry_id', 'account_id', 'debit', 'credit', 'cost_center_id'],
                'journal_entry_lines_ledger_index'
            );
        });
    }

    public function down(): void
    {
        // The foreign key of journal_entry_id keeps its own index
        Schema::table('journal_entry_lines', fn (Blueprint $table) => $table->dropIndex('journal_entry_lines_ledger_index'));
        Schema::table('journal_entries', fn (Blueprint $table) => $table->dropIndex('journal_entries_ledger_index'));
    }
};
