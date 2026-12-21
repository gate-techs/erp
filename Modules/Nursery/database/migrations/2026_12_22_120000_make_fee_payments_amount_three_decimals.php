<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Kuwaiti dinar has 3 decimals (fils); 2 decimals rounded imported installments such as 205.556.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE fee_payments MODIFY amount DECIMAL(12,3) NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE fee_payments MODIFY amount DECIMAL(10,2) NOT NULL');
    }
};
