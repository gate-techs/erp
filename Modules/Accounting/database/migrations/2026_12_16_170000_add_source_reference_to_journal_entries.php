<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotency key for entries generated from an external movement.
 *
 * The student / store tables belong to another system on the same database.
 * Every entry generated from one of their rows carries a source reference
 * ("fee_payment:18") and the database itself refuses a second entry for the
 * same movement, even if the command runs twice or two runs overlap.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('journal_entries')) {
            return;
        }

        if (!Schema::hasColumn('journal_entries', 'source_reference')) {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->string('source_reference', 191)->nullable()->after('reference');
            });
        }

        try {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->unique(['entity_id', 'source_reference'], 'je_entity_source_reference_unique');
            });
        } catch (\Throwable $e) {
            // The index already exists: nothing to do.
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('journal_entries') || !Schema::hasColumn('journal_entries', 'source_reference')) {
            return;
        }

        try {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->dropUnique('je_entity_source_reference_unique');
            });
        } catch (\Throwable $e) {
            // Nothing to drop.
        }

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropColumn('source_reference');
        });
    }
};
