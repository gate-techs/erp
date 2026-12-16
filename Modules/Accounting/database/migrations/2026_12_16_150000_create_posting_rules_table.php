<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_posting_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities', 'id', 'apr_entity_fk')->cascadeOnDelete();
            $table->string('module', 40)->default('purchases'); // purchases, sales, etc.
            $table->string('rule_key', 60); // purchase_credit, purchase_cash, purchase_discount, supplier_payment
            $table->string('title_ar');
            $table->string('title_en');
            $table->string('description_ar')->nullable();
            $table->string('description_en')->nullable();
            $table->foreignId('debit_account_id')->nullable()->constrained('accounts', 'id', 'apr_debit_fk')->nullOnDelete();
            $table->foreignId('credit_account_id')->nullable()->constrained('accounts', 'id', 'apr_credit_fk')->nullOnDelete();
            $table->foreignId('journal_id')->nullable()->constrained('journals', 'id', 'apr_journal_fk')->nullOnDelete();
            $table->boolean('auto_post')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['entity_id', 'rule_key'], 'apr_entity_key_unique');
            $table->index(['entity_id', 'module'], 'apr_entity_module_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_posting_rules');
    }
};
