<?php

namespace Modules\HR\Services;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Modules\HR\Enums\EmployeeStatus;
use Modules\HR\Enums\InstallmentStatus;
use Modules\HR\Enums\LeaveRequestStatus;
use Modules\HR\Enums\LoanStatus;
use Modules\HR\Enums\PayrollPaymentStatus;
use Modules\HR\Enums\PayrollStatus;
use Modules\HR\Enums\PenaltyStatus;
use Modules\HR\Enums\PermissionRequestStatus;
use Modules\HR\Enums\RewardPaymentMethod;
use Modules\HR\Enums\RewardStatus;
use Modules\HR\Models\Attendance;
use Modules\HR\Models\Employee;
use Modules\HR\Models\HrWorkPolicy;
use Modules\HR\Models\LeaveRequest;
use Modules\HR\Models\LoanInstallment;
use Modules\HR\Models\OfficialHoliday;
use Modules\HR\Models\Payroll;
use Modules\HR\Models\PayrollItem;
use Modules\HR\Models\Penalty;
use Modules\HR\Models\PermissionRequest;
use Modules\HR\Models\Reward;
use Modules\HR\Repositories\Contracts\PayrollRepositoryInterface;

class PayrollService
{
    public function __construct(
        protected PayrollRepositoryInterface $payrollRepo
    ) {}

    /**
     * Generate a new monthly payroll run with automated 1-click calculations.
     *
     * @throws Exception
     */
    public function generatePayroll(string $month, ?int $branchId, ?string $title, ?string $notes, int $userId, bool $isHeadOffice = false): Payroll
    {
        // 1. Check for duplicate active payroll run for the same month & scope
        $existsQuery = Payroll::where('payroll_month', $month)
            ->where('status', '!=', PayrollStatus::CANCELLED->value);

        if ($isHeadOffice) {
            $existsQuery->where('is_head_office', true);
        } elseif ($branchId) {
            $existsQuery->where('branch_id', $branchId)->where('is_head_office', false);
        } else {
            $existsQuery->whereNull('branch_id')->where('is_head_office', false);
        }

        if ($existsQuery->exists()) {
            throw new Exception(__('A payroll run for this month and branch scope already exists and is active.'));
        }

        return DB::transaction(function () use ($month, $branchId, $title, $notes, $userId, $isHeadOffice) {
            // 2. Determine date range (respecting monthly cutoff policy if enabled)
            $period    = HrWorkPolicy::getPayrollPeriod($month);
            $startDate = $period['start'];
            $endDate   = $period['end'];
            // The cutoff only shifts transactions; the salary itself always covers the calendar month
            $salaryStartDate = Carbon::createFromFormat('!Y-m', $month)->toDateString();

            // 3. Create Draft Master Payroll
            $defaultTitle = $title ?: ($isHeadOffice
                ? __('Head Office Payroll - :month', ['month' => $month])
                : __('Monthly Payroll - :month', ['month' => $month]));
            $payroll = $this->payrollRepo->create([
                'payroll_month'  => $month,
                'title'          => $defaultTitle,
                'branch_id'      => $isHeadOffice ? null : $branchId,
                'is_head_office' => $isHeadOffice,
                'status'         => PayrollStatus::DRAFT->value,
                'notes'          => $notes,
                'created_by'     => $userId,
            ]);

            // 4. Fetch eligible active employees (exclude employees hired after this payroll month)
            $empQuery = Employee::with(['allowances.allowanceType', 'bank', 'jobTitle', 'department', 'primaryBranch', 'workSchedule.days'])
                ->where('status', EmployeeStatus::ACTIVE->value)
                ->where(function ($q) use ($endDate) {
                    $q->whereNull('hire_date')->orWhereDate('hire_date', '<=', $endDate);
                });

            if ($isHeadOffice) {
                $empQuery->where('is_head_office', true);
            } elseif ($branchId) {
                $empQuery->where('primary_branch_id', $branchId)->where('is_head_office', false);
            }

            $employees = $empQuery->get();

            if ($employees->isEmpty()) {
                throw new Exception(__('No active employees found to generate payroll for this scope.'));
            }

            // Work policy constants
            $monthDays = (float) HrWorkPolicy::getVal('payroll_month_days', 26);
            $dailyHours = 8.0;

            $itemsData = [];

            foreach ($employees as $emp) {
                $basicSalary = (float) ($emp->basic_salary ?? 0);
                $dailyRate = $monthDays > 0 ? ($basicSalary / $monthDays) : ($basicSalary / 26);
                $hourlyRate = (float) ($emp->hourly_rate > 0 ? $emp->hourly_rate : ($dailyRate / $dailyHours));

                // A. Allowances
                $allowancesAmount = 0.0;
                $allowancesBreakdown = [];
                if ($emp->allowances) {
                    foreach ($emp->allowances as $allowance) {
                        $amt = (float) $allowance->amount;
                        if ($allowance->is_percentage) {
                            $amt = ($basicSalary * $amt) / 100.0;
                        }
                        $allowancesAmount += $amt;
                        $allowancesBreakdown[] = [
                            'name'   => $allowance->allowanceType?->name ?? __('Allowance'),
                            'amount' => round($amt, 2),
                        ];
                    }
                }

                $isHeadOfficeEmployee = (bool) ($emp->is_head_office || $isHeadOffice);

                // B. Overtime (from Attendances — excluded for Head Office employees)
                if ($isHeadOfficeEmployee) {
                    $overtimeMinutes = 0;
                    $overtimeHours = 0.0;
                    $overtimeAmount = 0.0;
                } else {
                    $overtimeMinutes = (int) Attendance::where('employee_id', $emp->id)
                        ->whereBetween('date', [$startDate, $endDate])
                        ->sum('overtime_minutes');

                    $overtimeHours = round($overtimeMinutes / 60, 2);
                    $overtimeAmount = round($overtimeHours * $hourlyRate * 1.25, 2);
                }

                // C. Rewards (approved & scheduled for this month or general)
                $rewardsAmount = (float) Reward::where('employee_id', $emp->id)
                    ->where('status', RewardStatus::APPROVED->value)
                    ->where('payment_method', RewardPaymentMethod::NEXT_PAYROLL->value)
                    ->where(function ($q) use ($month, $endDate) {
                        $q->where('payroll_month', $month)
                            ->orWhere(function ($sub) use ($endDate) {
                                $sub->whereNull('payroll_month')->whereDate('award_date', '<=', $endDate);
                            });
                    })
                    ->sum('amount');

                $extraHireDays = $this->calculatePostCutoffHireExtraDays($emp, $month, $period);
                $otherEarnings = $extraHireDays > 0 ? round($extraHireDays * $dailyRate, 2) : 0.00;
                $itemNotes = $extraHireDays > 0
                    ? __('Includes :days extra day(s) from post-cutoff hire date (:date)', ['days' => $extraHireDays, 'date' => Carbon::parse($emp->hire_date)->toDateString()])
                    : null;

                $grossSalary = round($basicSalary + $allowancesAmount + $overtimeAmount + $rewardsAmount + $otherEarnings, 2);

                // D. Pre-hire proration + Absence & E. Lateness Deductions
                $preHireDays = $this->calculatePreHireDeductionDays($emp, $salaryStartDate, $endDate, $monthDays);
                $attendanceStartDate = $emp->hire_date
                    ? Carbon::parse($emp->hire_date)->max(Carbon::parse($startDate))->toDateString()
                    : $startDate;

                if ($isHeadOfficeEmployee) {
                    $absenceDays = $preHireDays;
                    $absenceDeduction = round($absenceDays * $dailyRate, 2);
                    $lateMinutes = 0;
                    $lateDeduction = 0.0;
                } else {
                    $absenceDays = $this->calculateAbsenceDays($emp, $attendanceStartDate, $endDate, $monthDays, $preHireDays);
                    $absenceDeduction = round($absenceDays * $dailyRate, 2);

                    $lateMinutes = (int) Attendance::where('employee_id', $emp->id)
                        ->whereBetween('date', [$attendanceStartDate, $endDate])
                        ->sum('late_minutes');

                    $lateDeduction = round(($lateMinutes / 60) * $hourlyRate, 2);
                }

                // F. Loan Installments (Pending or Postponed & due this month, for Approved or Disbursed loans)
                $loansDeduction = $this->calculateEmployeeLoansDeduction($emp->id, $startDate, $endDate);

                // G. Penalties (approved & scheduled for this month)
                $penaltiesDeduction = $this->calculateEmployeePenaltiesDeduction($emp->id, $month);

                // H. Social Insurance (if percentage configured)
                $insurancePercentage = (float) ($emp->social_insurance_percentage ?? 0);
                $insuranceDeduction = $insurancePercentage > 0 ? round(($basicSalary * $insurancePercentage) / 100, 2) : 0.0;

                $totalDeductions = round($absenceDeduction + $lateDeduction + $loansDeduction + $penaltiesDeduction + $insuranceDeduction, 2);
                $netSalary = max(0.00, round($grossSalary - $totalDeductions, 2));

                $bankName = $emp->bank ? $emp->bank->name : null;

                $itemsData[] = [
                    'payroll_id'          => $payroll->id,
                    'employee_id'         => $emp->id,
                    'basic_salary'        => $basicSalary,
                    'allowances_amount'   => $allowancesAmount,
                    'allowances_breakdown'=> json_encode($allowancesBreakdown),
                    'overtime_hours'      => $overtimeHours,
                    'overtime_amount'     => $overtimeAmount,
                    'rewards_amount'      => $rewardsAmount,
                    'other_earnings'      => $otherEarnings,
                    'gross_salary'        => $grossSalary,
                    'absence_days'        => $absenceDays,
                    'absence_deduction'   => $absenceDeduction,
                    'late_minutes'        => $lateMinutes,
                    'late_deduction'      => $lateDeduction,
                    'loans_deduction'     => $loansDeduction,
                    'penalties_deduction' => $penaltiesDeduction,
                    'insurance_deduction' => $insuranceDeduction,
                    'other_deductions'    => 0.00,
                    'total_deductions'    => $totalDeductions,
                    'net_salary'          => $netSalary,
                    'bank_name'           => $bankName,
                    'account_number'      => $emp->account_number,
                    'iban'                => $emp->iban,
                    'payment_status'      => PayrollPaymentStatus::PENDING->value,
                    'notes'               => $itemNotes,
                    'created_at'          => now(),
                    'updated_at'          => now(),
                ];
            }

            // Insert all payroll items in bulk
            PayrollItem::insert($itemsData);

            // Re-aggregate and update master payroll totals
            $this->syncPayrollTotals($payroll);

            return $payroll->fresh(['items', 'branch']);
        });
    }

    /**
     * Recalculate all items in a draft payroll.
     *
     * @throws Exception
     */
    public function recalculate(Payroll $payroll): Payroll
    {
        if ($payroll->status !== PayrollStatus::DRAFT) {
            throw new Exception(__('Only draft payrolls can be recalculated.'));
        }

        return DB::transaction(function () use ($payroll) {
            // Remove old items
            $payroll->items()->delete();

            $month     = $payroll->payroll_month;
            $period    = HrWorkPolicy::getPayrollPeriod($month);
            $startDate = $period['start'];
            $endDate   = $period['end'];
            // The cutoff only shifts transactions; the salary itself always covers the calendar month
            $salaryStartDate = Carbon::createFromFormat('!Y-m', $month)->toDateString();

            $empQuery = Employee::with(['allowances.allowanceType', 'bank', 'workSchedule.days'])
                ->where('status', EmployeeStatus::ACTIVE->value)
                ->where(function ($q) use ($endDate) {
                    $q->whereNull('hire_date')->orWhereDate('hire_date', '<=', $endDate);
                });

            if ($payroll->is_head_office) {
                $empQuery->where('is_head_office', true);
            } elseif ($payroll->branch_id) {
                $empQuery->where('primary_branch_id', $payroll->branch_id)->where('is_head_office', false);
            }

            $employees = $empQuery->get();
            $monthDays = (float) HrWorkPolicy::getVal('payroll_month_days', 26);
            $dailyHours = 8.0;

            $itemsData = [];
            foreach ($employees as $emp) {
                $basicSalary = (float) ($emp->basic_salary ?? 0);
                $dailyRate = $monthDays > 0 ? ($basicSalary / $monthDays) : ($basicSalary / 26);
                $hourlyRate = (float) ($emp->hourly_rate > 0 ? $emp->hourly_rate : ($dailyRate / $dailyHours));

                $allowancesAmount = 0.0;
                $allowancesBreakdown = [];
                if ($emp->allowances) {
                    foreach ($emp->allowances as $allowance) {
                        $amt = (float) $allowance->amount;
                        if ($allowance->is_percentage) {
                            $amt = ($basicSalary * $amt) / 100.0;
                        }
                        $allowancesAmount += $amt;
                        $allowancesBreakdown[] = [
                            'name'   => $allowance->allowanceType?->name ?? __('Allowance'),
                            'amount' => round($amt, 2),
                        ];
                    }
                }

                $isHeadOfficeEmployee = (bool) ($emp->is_head_office || $payroll->is_head_office);

                if ($isHeadOfficeEmployee) {
                    $overtimeMinutes = 0;
                    $overtimeHours = 0.0;
                    $overtimeAmount = 0.0;
                } else {
                    $overtimeMinutes = (int) Attendance::where('employee_id', $emp->id)
                        ->whereBetween('date', [$startDate, $endDate])
                        ->sum('overtime_minutes');

                    $overtimeHours = round($overtimeMinutes / 60, 2);
                    $overtimeAmount = round($overtimeHours * $hourlyRate * 1.25, 2);
                }

                $rewardsAmount = (float) Reward::where('employee_id', $emp->id)
                    ->where('status', RewardStatus::APPROVED->value)
                    ->where('payment_method', RewardPaymentMethod::NEXT_PAYROLL->value)
                    ->where(function ($q) use ($month, $endDate) {
                        $q->where('payroll_month', $month)
                            ->orWhere(function ($sub) use ($endDate) {
                                $sub->whereNull('payroll_month')->whereDate('award_date', '<=', $endDate);
                            });
                    })
                    ->sum('amount');

                $extraHireDays = $this->calculatePostCutoffHireExtraDays($emp, $month, $period);
                $otherEarnings = $extraHireDays > 0 ? round($extraHireDays * $dailyRate, 2) : 0.00;
                $itemNotes = $extraHireDays > 0
                    ? __('Includes :days extra day(s) from post-cutoff hire date (:date)', ['days' => $extraHireDays, 'date' => Carbon::parse($emp->hire_date)->toDateString()])
                    : null;

                $grossSalary = round($basicSalary + $allowancesAmount + $overtimeAmount + $rewardsAmount + $otherEarnings, 2);

                $preHireDays = $this->calculatePreHireDeductionDays($emp, $salaryStartDate, $endDate, $monthDays);
                $attendanceStartDate = $emp->hire_date
                    ? Carbon::parse($emp->hire_date)->max(Carbon::parse($startDate))->toDateString()
                    : $startDate;

                if ($isHeadOfficeEmployee) {
                    $absenceDays = $preHireDays;
                    $absenceDeduction = round($absenceDays * $dailyRate, 2);
                    $lateMinutes = 0;
                    $lateDeduction = 0.0;
                } else {
                    $absenceDays = $this->calculateAbsenceDays($emp, $attendanceStartDate, $endDate, $monthDays, $preHireDays);
                    $absenceDeduction = round($absenceDays * $dailyRate, 2);

                    $lateMinutes = (int) Attendance::where('employee_id', $emp->id)
                        ->whereBetween('date', [$attendanceStartDate, $endDate])
                        ->sum('late_minutes');

                    $lateDeduction = round(($lateMinutes / 60) * $hourlyRate, 2);
                }

                $loansDeduction = $this->calculateEmployeeLoansDeduction($emp->id, $startDate, $endDate);

                $penaltiesDeduction = $this->calculateEmployeePenaltiesDeduction($emp->id, $month);

                $insurancePercentage = (float) ($emp->social_insurance_percentage ?? 0);
                $insuranceDeduction = $insurancePercentage > 0 ? round(($basicSalary * $insurancePercentage) / 100, 2) : 0.0;

                $totalDeductions = round($absenceDeduction + $lateDeduction + $loansDeduction + $penaltiesDeduction + $insuranceDeduction, 2);
                $netSalary = max(0.00, round($grossSalary - $totalDeductions, 2));

                $bankName = $emp->bank ? $emp->bank->name : null;

                $itemsData[] = [
                    'payroll_id'          => $payroll->id,
                    'employee_id'         => $emp->id,
                    'basic_salary'        => $basicSalary,
                    'allowances_amount'   => $allowancesAmount,
                    'allowances_breakdown'=> json_encode($allowancesBreakdown),
                    'overtime_hours'      => $overtimeHours,
                    'overtime_amount'     => $overtimeAmount,
                    'rewards_amount'      => $rewardsAmount,
                    'other_earnings'      => $otherEarnings,
                    'gross_salary'        => $grossSalary,
                    'absence_days'        => $absenceDays,
                    'absence_deduction'   => $absenceDeduction,
                    'late_minutes'        => $lateMinutes,
                    'late_deduction'      => $lateDeduction,
                    'loans_deduction'     => $loansDeduction,
                    'penalties_deduction' => $penaltiesDeduction,
                    'insurance_deduction' => $insuranceDeduction,
                    'other_deductions'    => 0.00,
                    'total_deductions'    => $totalDeductions,
                    'net_salary'          => $netSalary,
                    'bank_name'           => $bankName,
                    'account_number'      => $emp->account_number,
                    'iban'                => $emp->iban,
                    'payment_status'      => PayrollPaymentStatus::PENDING->value,
                    'notes'               => $itemNotes,
                    'created_at'          => now(),
                    'updated_at'          => now(),
                ];
            }

            PayrollItem::insert($itemsData);
            $this->syncPayrollTotals($payroll);

            return $payroll->fresh(['items', 'branch']);
        });
    }

    /**
     * Total days to deduct for absence, including the days before the hire date.
     *
     * - A past working day with no attendance counts as absence unless it is covered by a leave
     *   request, a permission request or an official holiday (same reading as the attendance report).
     * - Friday is an official holiday and is never deducted.
     * - Saturday is deducted only when the absence runs through it (Thursday and Sunday both absent).
     * - Every attended or excused day stays paid, whatever the length of the month.
     */
    protected function calculateAbsenceDays(Employee $emp, string $startDate, string $endDate, float $monthDays, float $preHireDays = 0.0): float
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end   = Carbon::parse($endDate)->startOfDay();

        // Look slightly past both edges so a Saturday at the start/end of the month sees its neighbours
        $from = $start->copy()->subDays(2)->toDateString();
        $to   = $end->copy()->addDay()->toDateString();

        $statuses = Attendance::where('employee_id', $emp->id)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->get(['date', 'status'])
            ->mapWithKeys(fn ($a) => [
                Carbon::parse($a->date)->toDateString() => $a->status instanceof \BackedEnum ? $a->status->value : $a->status,
            ]);

        $excused  = $this->getExcusedDates($emp, $from, $to);
        $hireDate = $emp->hire_date ? Carbon::parse($emp->hire_date)->startOfDay() : null;
        $today    = Carbon::today();

        // Days nobody has attendance for (e.g. not imported yet) are not evidence of absence
        $daysWithData = Attendance::whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->distinct()
            ->pluck('date')
            ->mapWithKeys(fn ($d) => [Carbon::parse($d)->toDateString() => true]);

        $isAbsent = function (Carbon $day) use ($statuses, $excused, $hireDate, $today, $daysWithData, $emp): bool {
            $key = $day->toDateString();
            if (isset($excused[$key]) || ($hireDate && $day->lt($hireDate))) {
                return false;
            }
            if ($statuses->has($key)) {
                return $statuses->get($key) === 'absent';
            }

            return ! $emp->is_attendance_exempt && $day->lt($today) && $daysWithData->has($key);
        };

        $absent = 0;
        $paid   = 0;
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            if ($day->isFriday()) {
                continue;
            }

            $key       = $day->toDateString();
            $hasRecord = $statuses->has($key) && $statuses->get($key) !== 'absent';

            if ($day->isSaturday()) {
                if ($hasRecord) {
                    $paid++;
                } elseif (! isset($excused[$key]) && $isAbsent($day->copy()->subDays(2)) && $isAbsent($day->copy()->addDay())) {
                    $absent++;
                }
                continue;
            }

            if ($isAbsent($day)) {
                $absent++;
            } elseif ($hasRecord || isset($excused[$key])) {
                $paid++;
            }
        }

        return max($preHireDays, min($preHireDays + $absent, max(0.0, $monthDays - $paid)));
    }

    /**
     * Dates (Y-m-d => true) on which an employee has a leave, permission or official holiday.
     */
    protected function getExcusedDates(Employee $emp, string $from, string $to): array
    {
        $dates = [];
        $addRange = function ($rangeStart, $rangeEnd) use (&$dates, $from, $to) {
            $day  = Carbon::parse($rangeStart)->startOfDay()->max(Carbon::parse($from));
            $last = Carbon::parse($rangeEnd)->startOfDay()->min(Carbon::parse($to));
            for ($day = $day->copy(); $day->lte($last); $day->addDay()) {
                $dates[$day->toDateString()] = true;
            }
        };

        LeaveRequest::where('employee_id', $emp->id)
            ->whereIn('status', [
                LeaveRequestStatus::PENDING->value,
                LeaveRequestStatus::MANAGER_APPROVED->value,
                LeaveRequestStatus::APPROVED->value,
            ])
            ->whereDate('start_date', '<=', $to)
            ->whereDate('end_date', '>=', $from)
            ->get(['start_date', 'end_date'])
            ->each(fn ($leave) => $addRange($leave->start_date, $leave->end_date));

        PermissionRequest::where('employee_id', $emp->id)
            ->whereIn('status', [
                PermissionRequestStatus::PENDING->value,
                PermissionRequestStatus::MANAGER_APPROVED->value,
                PermissionRequestStatus::APPROVED->value,
            ])
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->get(['date'])
            ->each(fn ($permission) => $addRange($permission->date, $permission->date));

        OfficialHoliday::where('status', 'active')
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $emp->primary_branch_id))
            ->whereDate('start_date', '<=', $to)
            ->whereDate('end_date', '>=', $from)
            ->get(['start_date', 'end_date'])
            ->each(fn ($holiday) => $addRange($holiday->start_date, $holiday->end_date));

        return $dates;
    }

    /**
     * Calculate working days before an employee's hire date within a salary month.
     * $startDate is the first day of the calendar month, not the cutoff period start.
     * Excludes the employee's scheduled weekly off days (default Fri & Sat) and active official holidays
     * so weekends/holidays are never double-deducted from the payroll month-days basis (e.g. 26).
     */
    protected function calculatePreHireDeductionDays(Employee $emp, string $startDate, string $endDate, float $monthDays = 26.0): float
    {
        if (empty($emp->hire_date)) {
            return 0.0;
        }

        $periodStart = Carbon::parse($startDate)->startOfDay();
        $periodEnd   = Carbon::parse($endDate)->startOfDay();
        $hireDate    = Carbon::parse($emp->hire_date)->startOfDay();

        if ($hireDate->lte($periodStart)) {
            return 0.0;
        }

        if ($hireDate->gt($periodEnd)) {
            return $monthDays;
        }

        // Resolve employee's scheduled off days (Carbon dayOfWeek: 0=Sun..5=Fri, 6=Sat)
        if ($emp->workSchedule && $emp->workSchedule->days && $emp->workSchedule->days->isNotEmpty()) {
            $restDayIndices = $emp->workSchedule->days
                ->where('is_off_day', true)
                ->pluck('day_of_week')
                ->map(fn ($d) => (int) $d)
                ->toArray();
        } else {
            $restDayIndices = [5, 6]; // Default Fri, Sat (matches AttendanceService & LeaveRequestService)
        }

        $preHireEnd = $hireDate->copy()->subDay();

        // Collect active official holiday dates inside the pre-hire window
        $holidays = OfficialHoliday::where('status', 'active')
            ->where(function ($q) use ($periodStart, $preHireEnd) {
                $q->whereBetween('start_date', [$periodStart->toDateString(), $preHireEnd->toDateString()])
                    ->orWhereBetween('end_date', [$periodStart->toDateString(), $preHireEnd->toDateString()])
                    ->orWhere(function ($sub) use ($periodStart, $preHireEnd) {
                        $sub->where('start_date', '<=', $periodStart->toDateString())
                            ->where('end_date', '>=', $preHireEnd->toDateString());
                    });
            })
            ->get();

        $holidayDates = [];
        foreach ($holidays as $holiday) {
            $hStart = Carbon::parse($holiday->start_date)->startOfDay();
            $hEnd   = Carbon::parse($holiday->end_date)->startOfDay();
            for ($d = $hStart->copy(); $d->lte($hEnd); $d->addDay()) {
                $holidayDates[$d->toDateString()] = true;
            }
        }

        $preHireWorkingDays = 0;
        for ($cursor = $periodStart->copy(); $cursor->lte($preHireEnd); $cursor->addDay()) {
            if (in_array($cursor->dayOfWeek, $restDayIndices, true)) {
                continue;
            }
            if (isset($holidayDates[$cursor->toDateString()])) {
                continue;
            }
            $preHireWorkingDays++;
        }

        return min($monthDays, (float) $preHireWorkingDays);
    }

    /**
     * Calculate extra calendar days owed when an employee was hired in the previous
     * calendar month after the cutoff day (e.g. hired Dec 26 -> 4 days in a 30-day
     * month, 5 days in a 31-day month) so they are paid in the current month's payroll.
     */
    protected function calculatePostCutoffHireExtraDays(Employee $emp, string $month, array $period): int
    {
        if (empty($emp->hire_date) || empty($period['cutoff_enabled'])) {
            return 0;
        }

        $cutoffDay = (int) $period['cutoff_day'];
        $hireDate  = Carbon::parse($emp->hire_date)->startOfDay();
        $prevMonth = Carbon::createFromFormat('!Y-m', $month)->startOfMonth()->subMonthNoOverflow();

        if ($hireDate->format('Y-m') !== $prevMonth->format('Y-m') || $hireDate->day <= $cutoffDay) {
            return 0;
        }

        return max(0, $prevMonth->daysInMonth - $hireDate->day);
    }

    /**
     * Calculate due loan installments deduction for an employee in a date range.
     * Includes both APPROVED and DISBURSED loans with PENDING or POSTPONED installments.
     */
    protected function calculateEmployeeLoansDeduction(int $employeeId, string $startDate, string $endDate): float
    {
        return round((float) LoanInstallment::whereHas('loan', function ($q) use ($employeeId) {
            $q->where('employee_id', $employeeId)
                ->whereIn('status', [LoanStatus::APPROVED->value, LoanStatus::DISBURSED->value]);
        })
        ->whereIn('status', [InstallmentStatus::PENDING->value, InstallmentStatus::POSTPONED->value])
        ->whereBetween('due_date', [$startDate, $endDate])
        ->sum('amount'), 2);
    }

    /**
     * Sync loan deductions for an employee across any existing draft payroll runs.
     */
    public function syncEmployeeLoanDeductionsInDraftPayrolls(int $employeeId): int
    {
        $items = PayrollItem::with('payroll')
            ->where('employee_id', $employeeId)
            ->whereHas('payroll', fn($q) => $q->where('status', PayrollStatus::DRAFT->value))
            ->get();

        if ($items->isEmpty()) {
            return 0;
        }

        $updatedCount = 0;

        foreach ($items as $item) {
            $payroll = $item->payroll;
            if (!$payroll) {
                continue;
            }

            $period    = HrWorkPolicy::getPayrollPeriod($payroll->payroll_month);
            $startDate = $period['start'];
            $endDate   = $period['end'];

            $loansDeduction = $this->calculateEmployeeLoansDeduction($employeeId, $startDate, $endDate);
            if (round((float) $item->loans_deduction, 2) === $loansDeduction) {
                continue;
            }

            $totalDeductions = round(
                (float) $item->absence_deduction
                + (float) $item->late_deduction
                + $loansDeduction
                + (float) $item->penalties_deduction
                + (float) $item->insurance_deduction
                + (float) $item->other_deductions,
                2
            );
            $netSalary = max(0.00, round((float) $item->gross_salary - $totalDeductions, 2));

            $item->update([
                'loans_deduction'  => $loansDeduction,
                'total_deductions' => $totalDeductions,
                'net_salary'       => $netSalary,
            ]);

            $this->syncPayrollTotals($payroll);
            $updatedCount++;
        }

        return $updatedCount;
    }

    /**
     * Total penalties to deduct from an employee in the given payroll month (Y-m).
     */
    protected function calculateEmployeePenaltiesDeduction(int $employeeId, string $month): float
    {
        return round((float) Penalty::where('employee_id', $employeeId)->forPayroll($month)->sum('amount'), 2);
    }

    /**
     * Sync penalty deductions for an employee across any existing draft payroll runs,
     * leaving the other (possibly manually adjusted) figures untouched.
     */
    public function syncEmployeePenaltyDeductionsInDraftPayrolls(int $employeeId): int
    {
        $items = PayrollItem::with('payroll')
            ->where('employee_id', $employeeId)
            ->whereHas('payroll', fn($q) => $q->where('status', PayrollStatus::DRAFT->value))
            ->get();

        $updatedCount = 0;

        foreach ($items as $item) {
            $penaltiesDeduction = $this->calculateEmployeePenaltiesDeduction($employeeId, $item->payroll->payroll_month);
            if (round((float) $item->penalties_deduction, 2) === $penaltiesDeduction) {
                continue;
            }

            $totalDeductions = round(
                (float) $item->absence_deduction
                + (float) $item->late_deduction
                + (float) $item->loans_deduction
                + $penaltiesDeduction
                + (float) $item->insurance_deduction
                + (float) $item->other_deductions,
                2
            );

            $item->update([
                'penalties_deduction' => $penaltiesDeduction,
                'total_deductions'    => $totalDeductions,
                'net_salary'          => max(0.00, round((float) $item->gross_salary - $totalDeductions, 2)),
            ]);

            $this->syncPayrollTotals($item->payroll);
            $updatedCount++;
        }

        return $updatedCount;
    }

    /**
     * Remove a resigned/terminated employee from any draft payroll runs and resync totals.
     */
    public function removeEmployeeFromDraftPayrolls(int $employeeId): int
    {
        $draftPayrollIds = PayrollItem::query()
            ->where('employee_id', $employeeId)
            ->whereHas('payroll', fn($q) => $q->where('status', PayrollStatus::DRAFT->value))
            ->pluck('payroll_id')
            ->unique()
            ->all();

        if (empty($draftPayrollIds)) {
            return 0;
        }

        $deleted = PayrollItem::query()
            ->where('employee_id', $employeeId)
            ->whereIn('payroll_id', $draftPayrollIds)
            ->delete();

        foreach (Payroll::whereIn('id', $draftPayrollIds)->get() as $payroll) {
            $this->syncPayrollTotals($payroll);
        }

        return $deleted;
    }

    /**
     * Update an individual payroll item (e.g. manual adjustments).
     *
     * @throws Exception
     */
    public function updateItem(PayrollItem $item, array $data): PayrollItem
    {
        $payroll = $item->payroll;
        if ($payroll->status !== PayrollStatus::DRAFT) {
            throw new Exception(__('Only items in a draft payroll can be edited.'));
        }

        return DB::transaction(function () use ($item, $data, $payroll) {
            $isHeadOfficeEmployee = (bool) ($payroll->is_head_office || $item->employee?->is_head_office);

            $basicSalary       = isset($data['basic_salary']) ? (float) $data['basic_salary'] : (float) $item->basic_salary;
            $allowancesAmount  = isset($data['allowances_amount']) ? (float) $data['allowances_amount'] : (float) $item->allowances_amount;
            $overtimeAmount    = $isHeadOfficeEmployee ? 0.0 : (isset($data['overtime_amount']) ? (float) $data['overtime_amount'] : (float) $item->overtime_amount);
            $rewardsAmount     = isset($data['rewards_amount']) ? (float) $data['rewards_amount'] : (float) $item->rewards_amount;
            $otherEarnings     = isset($data['other_earnings']) ? (float) $data['other_earnings'] : (float) $item->other_earnings;

            $grossSalary = round($basicSalary + $allowancesAmount + $overtimeAmount + $rewardsAmount + $otherEarnings, 2);

            $absenceDeduction   = $isHeadOfficeEmployee ? 0.0 : (isset($data['absence_deduction']) ? (float) $data['absence_deduction'] : (float) $item->absence_deduction);
            $lateDeduction      = $isHeadOfficeEmployee ? 0.0 : (isset($data['late_deduction']) ? (float) $data['late_deduction'] : (float) $item->late_deduction);
            $loansDeduction     = isset($data['loans_deduction']) ? (float) $data['loans_deduction'] : (float) $item->loans_deduction;
            $penaltiesDeduction = isset($data['penalties_deduction']) ? (float) $data['penalties_deduction'] : (float) $item->penalties_deduction;
            $insuranceDeduction = isset($data['insurance_deduction']) ? (float) $data['insurance_deduction'] : (float) $item->insurance_deduction;
            $otherDeductions    = isset($data['other_deductions']) ? (float) $data['other_deductions'] : (float) $item->other_deductions;

            $totalDeductions = round($absenceDeduction + $lateDeduction + $loansDeduction + $penaltiesDeduction + $insuranceDeduction + $otherDeductions, 2);
            $netSalary = max(0.00, round($grossSalary - $totalDeductions, 2));

            $updatePayload = array_merge($data, [
                'basic_salary'        => $basicSalary,
                'allowances_amount'   => $allowancesAmount,
                'overtime_amount'     => $overtimeAmount,
                'rewards_amount'      => $rewardsAmount,
                'other_earnings'      => $otherEarnings,
                'gross_salary'        => $grossSalary,
                'absence_deduction'   => $absenceDeduction,
                'late_deduction'      => $lateDeduction,
                'loans_deduction'     => $loansDeduction,
                'penalties_deduction' => $penaltiesDeduction,
                'insurance_deduction' => $insuranceDeduction,
                'other_deductions'    => $otherDeductions,
                'total_deductions'    => $totalDeductions,
                'net_salary'          => $netSalary,
            ]);

            if ($isHeadOfficeEmployee) {
                $updatePayload['overtime_hours'] = 0.0;
                $updatePayload['absence_days']   = 0.0;
                $updatePayload['late_minutes']   = 0;
            }

            $item->update($updatePayload);

            $this->syncPayrollTotals($payroll);

            return $item->fresh();
        });
    }

    /**
     * Approve payroll run.
     *
     * @throws Exception
     */
    public function approve(Payroll $payroll, int $userId): Payroll
    {
        if ($payroll->status !== PayrollStatus::DRAFT) {
            throw new Exception(__('Only draft payrolls can be approved.'));
        }

        $payroll->update([
            'status'      => PayrollStatus::APPROVED->value,
            'approved_by' => $userId,
            'approved_at' => now(),
        ]);

        return $payroll->fresh();
    }

    /**
     * Disburse / Mark as Paid and synchronize all connected modules.
     *
     * @throws Exception
     */
    public function disburse(Payroll $payroll, int $userId): Payroll
    {
        if (!in_array($payroll->status, [PayrollStatus::DRAFT, PayrollStatus::APPROVED])) {
            throw new Exception(__('This payroll cannot be disbursed.'));
        }

        return DB::transaction(function () use ($payroll, $userId) {
            $month     = $payroll->payroll_month;
            $period    = HrWorkPolicy::getPayrollPeriod($month);
            $startDate = $period['start'];
            $endDate   = $period['end'];

            // 1. Mark payroll as Paid
            $payroll->update([
                'status'  => PayrollStatus::PAID->value,
                'paid_by' => $userId,
                'paid_at' => now(),
            ]);

            // 2. Mark all items as Paid
            $payroll->items()->update(['payment_status' => PayrollPaymentStatus::PAID->value]);

            // 3. Mark connected loan installments as Paid & sync parent loan balances
            $empIds = $payroll->items()->pluck('employee_id')->toArray();
            $dueInstallmentsQuery = LoanInstallment::whereHas('loan', function ($q) use ($empIds) {
                $q->whereIn('employee_id', $empIds)
                    ->whereIn('status', [LoanStatus::APPROVED->value, LoanStatus::DISBURSED->value]);
            })
            ->whereIn('status', [InstallmentStatus::PENDING->value, InstallmentStatus::POSTPONED->value])
            ->whereBetween('due_date', [$startDate, $endDate]);

            $affectedLoanIds = (clone $dueInstallmentsQuery)->pluck('loan_id')->unique()->toArray();

            $dueInstallmentsQuery->update([
                'status'      => InstallmentStatus::PAID->value,
                'paid_at'     => now(),
                'paid_amount' => DB::raw('amount'),
                'payroll_id'  => $payroll->id,
            ]);

            if (!empty($affectedLoanIds)) {
                $loans = \Modules\HR\Models\Loan::whereIn('id', $affectedLoanIds)->get();
                foreach ($loans as $loan) {
                    $totalPaid = (float) LoanInstallment::where('loan_id', $loan->id)
                        ->where('status', InstallmentStatus::PAID->value)
                        ->sum('paid_amount');
                    $remaining = max(0.00, round((float) $loan->amount - $totalPaid, 2));
                    $loanUpdate = [
                        'total_paid'       => $totalPaid,
                        'remaining_amount' => $remaining,
                    ];
                    if ($remaining <= 0.00) {
                        $loanUpdate['status'] = LoanStatus::PAID->value;
                    }
                    $loan->update($loanUpdate);
                }
            }

            // 4. Mark connected rewards as Paid
            Reward::whereIn('employee_id', $empIds)
                ->where('status', RewardStatus::APPROVED->value)
                ->where('payment_method', RewardPaymentMethod::NEXT_PAYROLL->value)
                ->where(function ($q) use ($month, $endDate) {
                    $q->where('payroll_month', $month)
                        ->orWhere(function ($sub) use ($endDate) {
                            $sub->whereNull('payroll_month')->whereDate('award_date', '<=', $endDate);
                        });
                })
                ->update([
                    'status'  => RewardStatus::PAID->value,
                    'paid_by' => $userId,
                    'paid_at' => now(),
                ]);

            // 5. Mark connected penalties as Deducted
            Penalty::whereIn('employee_id', $empIds)
                ->forPayroll($month)
                ->where('status', PenaltyStatus::APPROVED->value)
                ->update([
                    'status'      => PenaltyStatus::DEDUCTED->value,
                    'deducted_by' => $userId,
                    'deducted_at' => now(),
                ]);

            return $payroll->fresh();
        });
    }

    /**
     * Cancel payroll run.
     *
     * @throws Exception
     */
    public function cancel(Payroll $payroll, string $reason, int $userId): Payroll
    {
        if ($payroll->status === PayrollStatus::PAID) {
            throw new Exception(__('Paid/disbursed payrolls cannot be cancelled.'));
        }

        $payroll->update([
            'status'              => PayrollStatus::CANCELLED->value,
            'cancellation_reason' => $reason,
            'cancelled_by'        => $userId,
            'cancelled_at'        => now(),
        ]);

        return $payroll->fresh();
    }

    /**
     * Delete payroll run.
     *
     * @throws Exception
     */
    public function delete(Payroll $payroll): bool
    {
        if ($payroll->status === PayrollStatus::PAID) {
            throw new Exception(__('Paid payrolls cannot be deleted.'));
        }

        return DB::transaction(function () use ($payroll) {
            $payroll->items()->delete();
            return $this->payrollRepo->delete($payroll);
        });
    }

    /**
     * Synchronize and recalculate master payroll totals from its items.
     */
    protected function syncPayrollTotals(Payroll $payroll): void
    {
        $totals = $payroll->items()
            ->selectRaw('
                COUNT(*) as count,
                COALESCE(SUM(basic_salary), 0) as total_basic,
                COALESCE(SUM(allowances_amount), 0) as total_allowances,
                COALESCE(SUM(overtime_amount), 0) as total_overtime,
                COALESCE(SUM(rewards_amount), 0) as total_rewards,
                COALESCE(SUM(gross_salary), 0) as total_gross,
                COALESCE(SUM(absence_deduction), 0) as total_absence,
                COALESCE(SUM(loans_deduction), 0) as total_loans,
                COALESCE(SUM(penalties_deduction), 0) as total_penalties,
                COALESCE(SUM(total_deductions), 0) as total_deductions,
                COALESCE(SUM(net_salary), 0) as total_net
            ')
            ->first();

        $payroll->update([
            'employees_count'           => $totals->count ?? 0,
            'total_basic_salary'        => $totals->total_basic ?? 0,
            'total_allowances'          => $totals->total_allowances ?? 0,
            'total_overtime'            => $totals->total_overtime ?? 0,
            'total_rewards'             => $totals->total_rewards ?? 0,
            'total_gross'               => $totals->total_gross ?? 0,
            'total_absence_deduction'   => $totals->total_absence ?? 0,
            'total_loans_deduction'     => $totals->total_loans ?? 0,
            'total_penalties_deduction' => $totals->total_penalties ?? 0,
            'total_deductions'          => $totals->total_deductions ?? 0,
            'total_net'                 => $totals->total_net ?? 0,
        ]);
    }
}
