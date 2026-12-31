<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How each user arranged a report: the order of its columns, the hidden ones and the grouping.
 */
return new class extends Migration
{
    //--------------------------------------------------
    public function up(): void
    {
        Schema::create('accounting_report_layouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('report', 60);
            $table->json('settings');
            $table->timestamps();

            $table->unique(['user_id', 'report']);
        });
    }

    //--------------------------------------------------
    public function down(): void
    {
        Schema::dropIfExists('accounting_report_layouts');
    }
};
