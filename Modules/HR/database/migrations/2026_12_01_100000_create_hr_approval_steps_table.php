<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_approval_steps', function (Blueprint $table) {
            $table->id();
            $table->morphs('approvable');
            $table->unsignedTinyInteger('step_order');
            $table->string('step_name')->nullable();
            $table->string('approver_type')->default('user'); // 'user' or 'role'
            $table->foreignId('approver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approver_role_name')->nullable();
            $table->string('status')->default('pending'); // 'pending', 'approved', 'rejected', 'skipped'
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['approvable_type', 'approvable_id', 'step_order'], 'hr_approval_steps_morph_order_idx');
            $table->index(['approver_user_id', 'status'], 'hr_approval_steps_user_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_approval_steps');
    }
};
