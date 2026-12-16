<?php

namespace Modules\HR\Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Modules\HR\Enums\AttendanceSource;
use Modules\HR\Enums\AttendanceStatus;
use Modules\HR\Models\Attendance;
use Modules\HR\Models\Employee;
use Modules\HR\Models\OfficialHoliday;

class TodayAttendanceSeeder extends Seeder
{
    /**
     * Mark all active employees as present for today only using their normal
     * shift check-in and check-out times.
     */
    public function run(): void
    {
        $today     = Carbon::today();
        $dateStr   = $today->toDateString();
        $dayOfWeek = $today->dayOfWeek;

        $employees = Employee::with(['shift', 'workSchedule.days.shift'])
            ->where('status', 'active')
            ->get();

        if ($employees->isEmpty()) {
            $this->command?->warn('No active employees found.');
            return;
        }

        // Preload active official holidays covering today
        $holidays = OfficialHoliday::where('status', 'active')
            ->where('start_date', '<=', $dateStr)
            ->where('end_date', '>=', $dateStr)
            ->get();

        // Preload employees who already have an attendance record today (including soft-deleted)
        $existingEmployeeIds = Attendance::withTrashed()
            ->whereDate('date', $dateStr)
            ->whereIn('employee_id', $employees->pluck('id'))
            ->pluck('employee_id')
            ->flip();

        $created         = 0;
        $skippedExisting = 0;
        $skippedHoliday  = 0;
        $skippedOffDay   = 0;
        $skippedNotHired = 0;

        foreach ($employees as $employee) {
            // 1. Skip if employee's hire date is in the future
            if ($employee->hire_date && $today->lessThan($employee->hire_date->copy()->startOfDay())) {
                $skippedNotHired++;
                continue;
            }

            // 2. Skip if an attendance record already exists for today
            if ($existingEmployeeIds->has($employee->id)) {
                $skippedExisting++;
                continue;
            }

            // 3. Skip if today is an official holiday for this employee's branch
            $isHoliday = $holidays->contains(function ($holiday) use ($employee) {
                return empty($holiday->branch_id) || $holiday->branch_id == $employee->primary_branch_id;
            });

            if ($isHoliday) {
                $skippedHoliday++;
                continue;
            }

            // 4. Skip if today is an off/rest day in the employee's work schedule
            $scheduleDays = $employee->workSchedule?->days?->keyBy('day_of_week');
            $scheduleDay  = $scheduleDays[$dayOfWeek] ?? null;
            $isOffDay     = $scheduleDay ? (bool) $scheduleDay->is_off_day : in_array($dayOfWeek, [Carbon::FRIDAY, Carbon::SATURDAY], true);

            if ($isOffDay) {
                $skippedOffDay++;
                continue;
            }

            // 5. Resolve normal shift check-in / check-out times & required hours
            $shift    = $scheduleDay?->shift ?? $employee->shift;
            $checkIn  = $shift?->start_time ?? '08:00:00';
            $checkOut = $shift?->end_time ?? '16:00:00';

            $requiredHours = (float) ($shift?->total_hours ?? 0);
            if ($requiredHours <= 0) {
                if ($scheduleDay && (float) $scheduleDay->work_hours > 0) {
                    $requiredHours = (float) $scheduleDay->work_hours;
                } elseif ((float) ($employee->daily_working_hours ?? 0) > 0) {
                    $requiredHours = (float) $employee->daily_working_hours;
                } else {
                    $start = Carbon::parse($dateStr . ' ' . $checkIn);
                    $end   = Carbon::parse($dateStr . ' ' . $checkOut);
                    if ($end->lessThanOrEqualTo($start)) {
                        $end->addDay();
                    }
                    $requiredHours = round($start->diffInMinutes($end) / 60, 2);
                }
            }

            Attendance::create([
                'employee_id'         => $employee->id,
                'shift_id'            => $shift?->id,
                'date'                => $dateStr,
                'check_in'            => $checkIn,
                'check_out'           => $checkOut,
                'total_working_hours' => $requiredHours,
                'required_hours'      => $requiredHours,
                'late_minutes'        => 0,
                'early_leave_minutes' => 0,
                'overtime_minutes'    => 0,
                'status'              => AttendanceStatus::PRESENT->value,
                'check_in_source'     => AttendanceSource::MANUAL->value,
                'check_out_source'    => AttendanceSource::MANUAL->value,
                'is_manual_adjusted'  => false,
                'adjustment_reason'   => 'تحضير تلقائي بوقت الحضور والانصراف الطبيعي',
                'created_by'          => null,
            ]);

            $created++;
        }

        $this->command?->info(
            "TodayAttendanceSeeder ({$dateStr}): created={$created}, skipped_existing={$skippedExisting}, skipped_off_day={$skippedOffDay}, skipped_holiday={$skippedHoliday}, skipped_not_hired={$skippedNotHired}"
        );
    }
}
