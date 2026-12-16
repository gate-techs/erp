<?php

namespace Tests\Feature\Accounting;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Accounting\Services\StudentCollectionReportsService;
use Spatie\Permission\Middleware\PermissionMiddleware;

/**
 * The four student collection reports, over the other system's tables.
 *
 * Those tables are created here the way the legacy dump has them, then emptied
 * per test. Every report must read only: the suite also proves the rows are
 * unchanged after each report runs.
 */
class StudentReportsTest extends AccountingTestCase
{
    protected StudentCollectionReportsService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(PermissionMiddleware::class);
        $this->user->forceFill(['email_verified_at' => now()])->save();

        $this->createLegacyTables();
        $this->clearLegacyTables();

        $this->service = app(StudentCollectionReportsService::class);
    }

    protected function createLegacyTables(): void
    {
        if (!Schema::hasTable('students')) {
            Schema::create('students', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->unsignedBigInteger('nursery_id')->nullable();
                $table->tinyInteger('status')->default(1);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('student_translations')) {
            Schema::create('student_translations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('student_id');
                $table->string('locale');
                $table->string('name')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('semester_fees')) {
            Schema::create('semester_fees', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('semester_id')->nullable();
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->unsignedBigInteger('nursery_id')->nullable();
                $table->double('fee')->default(0);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('semester_fee_translations')) {
            Schema::create('semester_fee_translations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('semester_fee_id');
                $table->string('locale');
                $table->string('name')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('student_semester_fees')) {
            Schema::create('student_semester_fees', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('semester_fee_id')->nullable();
                $table->unsignedBigInteger('student_id')->nullable();
                $table->integer('months_count')->default(0);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('fee_payments')) {
            Schema::create('fee_payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('student_semester_fee_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->decimal('amount', 10, 2)->default(0);
                $table->date('payment_date')->nullable();
                $table->string('payment_method')->nullable();
                $table->string('payment_status')->nullable();
                $table->boolean('is_paid')->default(false);
                $table->boolean('is_cancelled')->default(false);
                $table->boolean('is_refunded')->default(false);
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    protected function clearLegacyTables(): void
    {
        foreach (['fee_payments', 'student_semester_fees', 'semester_fees', 'semester_fee_translations', 'student_translations', 'students'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }
    }

    protected function student(string $name, ?int $parentId = null, ?int $branchId = 1): int
    {
        $id = (int) DB::table('students')->insertGetId([
            'parent_id' => $parentId,
            'branch_id' => $branchId,
            'nursery_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('student_translations')->insert([
            'student_id' => $id, 'locale' => 'ar', 'name' => $name,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    protected function fee(string $name, float $amount, int $months = 1): int
    {
        $id = (int) DB::table('semester_fees')->insertGetId([
            'semester_id' => 1, 'branch_id' => 1, 'nursery_id' => 1, 'fee' => $amount,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('semester_fee_translations')->insert([
            'semester_fee_id' => $id, 'locale' => 'ar', 'name' => $name,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    protected function assignment(int $studentId, int $semesterFeeId, int $months = 1): int
    {
        return (int) DB::table('student_semester_fees')->insertGetId([
            'semester_fee_id' => $semesterFeeId,
            'student_id' => $studentId,
            'months_count' => $months,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function payment(int $assignmentId, float $amount, string $date, bool $paid = true, string $method = 'cash', string $status = 'PAID'): int
    {
        return (int) DB::table('fee_payments')->insertGetId([
            'student_semester_fee_id' => $assignmentId,
            'user_id' => $this->user->id,
            'amount' => $amount,
            'payment_date' => $date,
            'payment_method' => $method,
            'payment_status' => $status,
            'is_paid' => $paid ? 1 : 0,
            'is_cancelled' => 0,
            'is_refunded' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    //==================================================================
    // 1. Overdue
    //==================================================================

    public function test_overdue_counts_unpaid_fees_and_days_late(): void
    {
        $student = $this->student('سارة');
        $fee = $this->fee('رسوم الفصل الأول', 500);
        $assignment = $this->assignment($student, $fee);

        $this->payment($assignment, 500, now()->subDays(40)->toDateString(), false, 'Pending', 'UNPAID');
        $this->payment($assignment, 300, now()->subDays(5)->toDateString(), false, 'Pending', 'UNPAID');

        $data = $this->service->overdue([]);

        $this->assertFalse($data['unavailable']);
        $this->assertSame(800.0, (float) $data['total']);
        $this->assertSame(1, $data['students_count']);
        $this->assertCount(2, $data['documents']);
        $this->assertSame(40, $data['documents'][0]['days']);
        $this->assertSame(500.0, (float) $data['buckets']['31-60']);
        $this->assertSame(300.0, (float) $data['buckets']['0-30']);
    }

    public function test_overdue_ignores_paid_rows_and_future_dates(): void
    {
        $student = $this->student('عمر');
        $fee = $this->fee('رسوم', 300);
        $assignment = $this->assignment($student, $fee);

        $this->payment($assignment, 300, now()->subDays(10)->toDateString(), true);
        $this->payment($assignment, 200, now()->addDays(10)->toDateString(), false, 'Pending', 'UNPAID');

        $data = $this->service->overdue([]);

        $this->assertSame(0.0, (float) $data['total']);
        $this->assertSame(0, $data['students_count']);
    }

    //==================================================================
    // 2. Collections by fee type
    //==================================================================

    public function test_collections_are_grouped_by_fee_type_and_by_day_and_month(): void
    {
        $student = $this->student('ليلى');
        $tuition = $this->fee('رسوم دراسية', 400);
        $bus = $this->fee('باص', 100);
        $assignment = $this->assignment($student, $tuition);
        $busAssignment = $this->assignment($student, $bus);

        $this->payment($assignment, 400, '2026-09-01', true, 'knet');
        $this->payment($busAssignment, 100, '2026-09-01', true, 'cash');
        $this->payment($busAssignment, 50, '2026-10-03', true, 'cash');

        $data = $this->service->collectionsByFeeType(['from_date' => '2026-09-01', 'to_date' => '2026-10-31']);

        $this->assertSame(550.0, (float) $data['total']);
        $this->assertCount(2, $data['types']);
        $this->assertSame('رسوم دراسية', $data['types'][0]['fee_name']);
        $this->assertSame(400.0, (float) $data['types'][0]['amount']);
        $this->assertSame('باص', $data['types'][1]['fee_name']);
        $this->assertSame(150.0, (float) $data['types'][1]['amount']);

        $days = collect($data['days'])->keyBy('date');
        $this->assertEqualsWithDelta(500.0, (float) $days['2026-09-01']['amount'], 0.001);

        $months = collect($data['months'])->keyBy('month');
        $this->assertEqualsWithDelta(500.0, (float) $months['2026-09']['amount'], 0.001);
        $this->assertEqualsWithDelta(50.0, (float) $months['2026-10']['amount'], 0.001);
    }

    public function test_collections_respect_the_period_filter(): void
    {
        $student = $this->student('نور');
        $fee = $this->fee('رسوم', 200);
        $assignment = $this->assignment($student, $fee);
        $this->payment($assignment, 200, '2026-01-15');

        $outside = $this->service->collectionsByFeeType(['from_date' => '2026-02-01', 'to_date' => '2026-02-28']);
        $inside = $this->service->collectionsByFeeType(['from_date' => '2026-01-01', 'to_date' => '2026-01-31']);

        $this->assertSame(0.0, (float) $outside['total']);
        $this->assertSame(200.0, (float) $inside['total']);
    }

    //==================================================================
    // 3. Balances
    //==================================================================

    public function test_balances_per_student_and_per_parent(): void
    {
        $parent = $this->user->id;
        $first = $this->student('الابن الأول', $parent);
        $second = $this->student('الابن الثاني', $parent);

        $fee = $this->fee('رسوم دراسية', 1000);
        $firstAssignment = $this->assignment($first, $fee, 2);
        $secondAssignment = $this->assignment($second, $fee, 1);

        $this->payment($firstAssignment, 1200, '2026-09-01');
        $this->payment($secondAssignment, 400, '2026-09-02');

        $data = $this->service->balances([]);

        $this->assertCount(2, $data['students']);
        $this->assertEqualsWithDelta(3000.0, (float) $data['expected_total'], 0.001);
        $this->assertEqualsWithDelta(1600.0, (float) $data['paid_total'], 0.001);
        $this->assertEqualsWithDelta(1400.0, (float) $data['remaining_total'], 0.001);

        $students = collect($data['students'])->keyBy('student_id');
        $this->assertEqualsWithDelta(2000.0, (float) $students[$first]['expected'], 0.001);
        $this->assertEqualsWithDelta(1200.0, (float) $students[$first]['paid'], 0.001);
        $this->assertEqualsWithDelta(800.0, (float) $students[$first]['remaining'], 0.001);
        $this->assertEqualsWithDelta(600.0, (float) $students[$second]['remaining'], 0.001);

        // One parent row, with the totals of both children.
        $this->assertCount(1, $data['parents']);
        $this->assertSame(2, $data['parents'][0]['students']);
        $this->assertEqualsWithDelta(1400.0, (float) $data['parents'][0]['remaining'], 0.001);
    }

    //==================================================================
    // 4. By payment method
    //==================================================================

    public function test_collections_by_payment_method_and_the_unset_bucket(): void
    {
        $student = $this->student('هدى');
        $fee = $this->fee('رسوم', 300);
        $assignment = $this->assignment($student, $fee);

        $this->payment($assignment, 300, '2026-09-01', true, 'knet');
        $this->payment($assignment, 200, '2026-09-02', true, 'cash');
        $this->payment($assignment, 100, '2026-09-03', true, 'Imported');

        $data = $this->service->byPaymentMethod(['from_date' => '2026-09-01', 'to_date' => '2026-09-30']);

        $methods = collect($data['methods'])->keyBy('method');
        $this->assertEqualsWithDelta(300.0, (float) $methods[__('KNET')]['amount'], 0.001);
        $this->assertEqualsWithDelta(200.0, (float) $methods[__('Cash')]['amount'], 0.001);
        $this->assertEqualsWithDelta(100.0, (float) $methods[StudentCollectionReportsService::NOT_SET]['amount'], 0.001);
        $this->assertSame(1, $data['placeholder_count']);
        $this->assertSame(600.0, (float) $data['total']);
    }

    //==================================================================
    // Read-only guarantee and screens
    //==================================================================

    public function test_the_reports_never_write_to_the_legacy_tables(): void
    {
        $student = $this->student('سامي');
        $fee = $this->fee('رسوم', 250);
        $assignment = $this->assignment($student, $fee);
        $this->payment($assignment, 250, now()->subDays(20)->toDateString(), false, 'Pending', 'UNPAID');

        $before = [
            'students' => DB::table('students')->orderBy('id')->get()->toArray(),
            'fee_payments' => DB::table('fee_payments')->orderBy('id')->get()->toArray(),
            'student_semester_fees' => DB::table('student_semester_fees')->orderBy('id')->get()->toArray(),
        ];

        $this->service->overdue([]);
        $this->service->collectionsByFeeType([]);
        $this->service->balances([]);
        $this->service->byPaymentMethod([]);

        foreach ($before as $table => $rows) {
            $this->assertEquals($rows, DB::table($table)->orderBy('id')->get()->toArray(), "The {$table} table must stay untouched.");
        }
    }

    public function test_the_four_screens_and_prints_render(): void
    {
        \Illuminate\Support\Facades\Gate::before(fn () => true);

        $student = $this->student('ريم');
        $fee = $this->fee('رسوم دراسية', 500);
        $assignment = $this->assignment($student, $fee);
        $this->payment($assignment, 500, now()->subDays(15)->toDateString(), false, 'Pending', 'UNPAID');

        $reports = [
            'students-overdue',
            'students-collections-by-fee',
            'students-balances',
            'students-by-payment-method',
        ];

        foreach ($reports as $report) {
            $this->get(route('accounting.reports.' . $report))->assertOk();
            $this->get(route('accounting.reports.' . $report . '.print'))->assertOk();
        }
    }

    public function test_the_excel_exports_download(): void
    {
        \Illuminate\Support\Facades\Gate::before(fn () => true);

        $student = $this->student('ماجد');
        $fee = $this->fee('رسوم', 300);
        $assignment = $this->assignment($student, $fee);
        $this->payment($assignment, 300, '2026-09-01');

        foreach (['students-overdue', 'students-collections-by-fee', 'students-balances', 'students-by-payment-method'] as $report) {
            $response = $this->get(route('accounting.reports.' . $report . '.export'));
            $response->assertOk();
            $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));
        }
    }

    public function test_a_missing_source_table_gives_an_empty_report_instead_of_an_error(): void
    {
        Schema::dropIfExists('fee_payments');

        $data = $this->service->overdue([]);

        $this->assertTrue($data['unavailable']);
        $this->assertSame(0.0, (float) $data['total']);
    }
}
