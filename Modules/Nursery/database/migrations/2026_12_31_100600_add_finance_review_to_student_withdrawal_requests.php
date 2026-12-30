<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD_SYSTEM = 'منسحب في النظام القديم%';

    public function up(): void
    {
        Schema::table('student_withdrawal_requests', function (Blueprint $table) {
            $table->string('finance_status', 20)->default('pending')->index();
            $table->date('withdrawal_date')->nullable();
            $table->text('finance_note')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            // When the student was marked as withdrawn
            $table->timestamp('applied_at')->nullable();
            // Registration form of a withdrawal that came from the old system
            $table->string('form_code', 100)->nullable()->index();
        });

        // The withdrawals of the old system are already decided
        foreach (DB::table('student_withdrawal_requests')->where('management_report', 'like', self::OLD_SYSTEM)->get(['id', 'date', 'management_report']) as $request) {
            DB::table('student_withdrawal_requests')->where('id', $request->id)->update([
                'finance_status' => 'approved',
                'withdrawal_date' => $request->date,
                'form_code' => preg_match('/S\d+-School .+?-\d{4}-\d{4}-\d+/', $request->management_report, $form) ? $form[0] : null,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('student_withdrawal_requests', function (Blueprint $table) {
            $table->dropColumn(['finance_status', 'withdrawal_date', 'finance_note', 'rejection_reason', 'reviewed_by', 'reviewed_at', 'applied_at', 'form_code']);
        });
    }
};
