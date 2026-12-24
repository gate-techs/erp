<?php

namespace Modules\EmployeePortal\Services;

use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Modules\HR\Enums\LeaveRequestStatus;
use Modules\HR\Enums\PermissionRequestStatus;
use Modules\HR\Models\Attendance;
use Modules\HR\Models\Employee;
use Modules\HR\Models\LeaveRequest;
use Modules\HR\Models\OfficialHoliday;
use Modules\HR\Models\PermissionRequest;

/**
 * Builds the employee's own day-by-day log for one month:
 * check-in / check-out, worked hours, late minutes, leaves (annual, sick, ...),
 * permissions and official holidays.
 */
class PortalAttendanceLogService
{
    /**
     * The employee linked to this user account only (no fallback to another employee).
     */
    public function employeeFor(?User $user): ?Employee
    {
        return $user ? Employee::where('user_id', $user->id)->first() : null;
    }

    /**
     * @return array{employee: ?Employee, month: Carbon, prevMonth: ?string, nextMonth: ?string, days: array, summary: array}
     */
    public function getMonthLog(?User $user, ?string $month): array
    {
        $today = Carbon::today();
        $monthStart = $this->parseMonth($month) ?? $today->copy()->startOfMonth();
        if ($monthStart->gt($today)) {
            $monthStart = $today->copy()->startOfMonth();
        }
        $monthEnd = $monthStart->copy()->endOfMonth();
        // Only show days up to today
        $lastDay = $monthEnd->gt($today) ? $today->copy() : $monthEnd->copy();

        $employee = $this->employeeFor($user);
        $base = [
            'employee'  => $employee,
            'month'     => $monthStart,
            'prevMonth' => $monthStart->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $monthStart->copy()->addMonth()->lte($today) ? $monthStart->copy()->addMonth()->format('Y-m') : null,
            'days'      => [],
            'summary'   => $this->emptySummary(),
        ];

        if (! $employee) {
            return $base;
        }

        $from = $monthStart->toDateString();
        $to = $lastDay->toDateString();

        $attendances = Attendance::where('employee_id', $employee->id)
            ->whereBetween('date', [$from, $to])
            ->get()
            ->keyBy(fn ($a) => Carbon::parse($a->date)->toDateString());

        $leaves = LeaveRequest::where('employee_id', $employee->id)
            ->whereNotIn('status', [LeaveRequestStatus::CANCELLED->value])
            ->whereDate('start_date', '<=', $to)
            ->whereDate('end_date', '>=', $from)
            ->orderBy('start_date')
            ->get();

        $permissions = PermissionRequest::where('employee_id', $employee->id)
            ->whereNotIn('status', [PermissionRequestStatus::CANCELLED->value])
            ->whereBetween('date', [$from, $to])
            ->orderBy('from_time')
            ->get()
            ->groupBy(fn ($p) => Carbon::parse($p->date)->toDateString());

        $branchId = $employee->primary_branch_id;
        $holidays = OfficialHoliday::with('translations')
            ->whereDate('start_date', '<=', $to)
            ->whereDate('end_date', '>=', $from)
            ->where(fn ($q) => $q->whereNull('branch_id')->when($branchId, fn ($qq) => $qq->orWhere('branch_id', $branchId)))
            ->get();

        $days = [];
        $summary = $this->emptySummary();

        // Newest day first
        foreach (array_reverse(iterator_to_array(CarbonPeriod::create($monthStart, $lastDay))) as $date) {
            $key = $date->toDateString();
            $att = $attendances->get($key);

            $dayLeaves = $leaves->filter(fn ($l) => Carbon::parse($l->start_date)->lte($date) && Carbon::parse($l->end_date)->gte($date))
                ->map(fn ($l) => [
                    'type'         => $l->leave_type?->value ?? (string) $l->leave_type,
                    'type_label'   => $l->leave_type?->label() ?? (string) $l->leave_type,
                    'status'       => $l->status?->value ?? (string) $l->status,
                    'status_label' => $l->status?->label() ?? (string) $l->status,
                    'range'        => Carbon::parse($l->start_date)->format('d/m') . ' - ' . Carbon::parse($l->end_date)->format('d/m'),
                    'days'         => (float) $l->days_count,
                ])->values()->all();

            $dayPermissions = ($permissions->get($key) ?? collect())->map(fn ($p) => [
                'type_label'   => $p->type?->label() ?? (string) $p->type,
                'status'       => $p->status?->value ?? (string) $p->status,
                'status_label' => $p->status?->label() ?? (string) $p->status,
                'from'         => $this->time($p->from_time),
                'to'           => $this->time($p->to_time),
                'hours'        => (float) $p->hours_count,
            ])->values()->all();

            $holiday = $holidays->first(fn ($h) => Carbon::parse($h->start_date)->lte($date) && Carbon::parse($h->end_date)->gte($date));

            $status = $att?->status?->value ?? ($att ? (string) $att->status : null);
            if (! $status) {
                $status = $holiday ? 'holiday' : (! empty($dayLeaves) ? 'on_leave' : 'no_record');
            }

            $day = [
                'date'          => $key,
                'day_number'    => $date->format('d'),
                'weekday'       => $date->locale(app()->getLocale())->translatedFormat('l'),
                'month_short'   => $date->locale(app()->getLocale())->translatedFormat('M'),
                'is_today'      => $date->isSameDay($today),
                'status'        => $status,
                'status_label'  => $this->statusLabel($status, $att),
                'check_in'      => $this->time($att?->check_in),
                'check_out'     => $this->time($att?->check_out),
                'worked_hours'  => $this->workedHours($att),
                'late_minutes'  => (int) ($att->late_minutes ?? 0),
                'early_minutes' => (int) ($att->early_leave_minutes ?? 0),
                'overtime_min'  => (int) ($att->overtime_minutes ?? 0),
                'leaves'        => $dayLeaves,
                'permissions'   => $dayPermissions,
                'holiday'       => $holiday ? ($holiday->translate(app()->getLocale())?->name ?? $holiday->translate('ar')?->name) : null,
            ];
            $days[] = $day;

            // Summary
            if (in_array($status, ['present', 'late', 'half_day'], true)) {
                $summary['present']++;
            }
            if ($status === 'late' || $day['late_minutes'] > 0) {
                $summary['late']++;
            }
            if ($status === 'absent') {
                $summary['absent']++;
            }
            if (! empty($dayLeaves) || $status === 'on_leave') {
                $summary['leave']++;
            }
            $summary['permissions'] += count($dayPermissions);
            $summary['hours'] += $day['worked_hours'];
            $summary['late_minutes'] += $day['late_minutes'];
        }

        $summary['hours'] = round($summary['hours'], 2);
        $base['days'] = $days;
        $base['summary'] = $summary;

        return $base;
    }

    /**
     * Counts for the "My Records" list.
     */
    public function recordCounts(?User $user): array
    {
        $employee = $this->employeeFor($user);
        if (! $employee) {
            return ['leaves_pending' => 0, 'permissions_pending' => 0];
        }

        $pending = [LeaveRequestStatus::PENDING->value, LeaveRequestStatus::MANAGER_APPROVED->value];

        return [
            'leaves_pending'      => LeaveRequest::where('employee_id', $employee->id)->whereIn('status', $pending)->count(),
            'permissions_pending' => PermissionRequest::where('employee_id', $employee->id)
                ->whereIn('status', [PermissionRequestStatus::PENDING->value, PermissionRequestStatus::MANAGER_APPROVED->value])->count(),
        ];
    }

    protected function parseMonth(?string $month): ?Carbon
    {
        if (! $month || ! preg_match('/^\d{4}-\d{2}$/', $month)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function time($value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value)->locale(app()->getLocale())->translatedFormat('h:i A');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    /**
     * Stored worked hours, or calculated from check-in / check-out when not stored.
     */
    protected function workedHours(?Attendance $att): float
    {
        if (! $att) {
            return 0.0;
        }
        if ((float) $att->total_working_hours > 0) {
            return (float) $att->total_working_hours;
        }
        if ($att->check_in && $att->check_out) {
            try {
                $in = Carbon::parse($att->check_in);
                $out = Carbon::parse($att->check_out);
                if ($out->gt($in)) {
                    return round($in->diffInMinutes($out) / 60, 2);
                }
            } catch (\Throwable) {
            }
        }

        return 0.0;
    }

    protected function statusLabel(string $status, ?Attendance $att): string
    {
        if ($att && $att->status && method_exists($att->status, 'label')) {
            return $att->status->label();
        }

        return match ($status) {
            'holiday'   => __('Holiday'),
            'on_leave'  => __('Leave'),
            'no_record' => __('No Record'),
            default     => __(ucfirst(str_replace('_', ' ', $status))),
        };
    }

    protected function emptySummary(): array
    {
        return ['present' => 0, 'late' => 0, 'absent' => 0, 'leave' => 0, 'permissions' => 0, 'hours' => 0.0, 'late_minutes' => 0];
    }
}
