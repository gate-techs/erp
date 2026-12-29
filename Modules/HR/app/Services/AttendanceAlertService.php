<?php

namespace Modules\HR\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\HR\Enums\AttendanceStatus;
use Modules\HR\Enums\LeaveRequestStatus;
use Modules\HR\Enums\PermissionRequestStatus;
use Modules\HR\Models\Attendance;
use Modules\HR\Models\Employee;
use Modules\HR\Models\LeaveRequest;
use Modules\HR\Models\OfficialHoliday;
use Modules\HR\Models\PermissionRequest;
use Modules\Settings\Services\Contracts\NotificationServiceInterface;

/**
 * Finds the employees who did not check in on a day and alerts the HR manager.
 */
class AttendanceAlertService
{
    /** Role that receives the alert (dashboard bell + mobile push). */
    public const RECIPIENT_ROLE = 'hr_manager';

    /** Shift times and "today" are Kuwait local time while the app runs in UTC. */
    public const TIMEZONE = 'Asia/Kuwait';

    /** Names listed in the notification text; the rest are shown as a count. */
    protected const MAX_NAMES = 10;

    public function __construct(
        protected NotificationServiceInterface $notificationService
    ) {}

    //======================
    public static function today(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }

    //======================
    /**
     * Active employees expected at work on the date who have no check-in.
     * Skips exempt and head office staff, rest days, official holidays, leave/permission
     * requests, and shifts that have not started yet.
     *
     * @return Collection<int, Employee>
     */
    public function getMissingEmployees(string $date): Collection
    {
        $day = Carbon::parse($date, self::TIMEZONE)->startOfDay();
        $now = Carbon::now(self::TIMEZONE);

        // Friday is a holiday and Saturday a rest day for everyone, whatever the work schedule says
        if ($day->greaterThan($now) || $day->isFriday() || $day->isSaturday()) {
            return collect();
        }

        $employees = Employee::with(['translations', 'department.translations', 'primaryBranch', 'shift.translations', 'workSchedule.days.shift.translations'])
            ->where('status', 'active')
            ->where(fn ($q) => $q->where('is_attendance_exempt', false)->orWhereNull('is_attendance_exempt'))
            ->where(fn ($q) => $q->where('is_head_office', false)->orWhereNull('is_head_office'))
            ->where(fn ($q) => $q->whereNull('hire_date')->orWhereDate('hire_date', '<=', $date))
            ->get();

        // A record without a check-in still counts as missing while it is absent/pending
        $accountedFor = Attendance::whereDate('date', $date)
            ->where(fn ($q) => $q->whereNotNull('check_in')
                ->orWhereNotIn('status', [AttendanceStatus::ABSENT->value, AttendanceStatus::PENDING->value]))
            ->pluck('employee_id');

        $onLeave = LeaveRequest::whereIn('status', [
            LeaveRequestStatus::PENDING->value,
            LeaveRequestStatus::MANAGER_APPROVED->value,
            LeaveRequestStatus::APPROVED->value,
        ])
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->pluck('employee_id');

        $onPermission = PermissionRequest::whereIn('status', [
            PermissionRequestStatus::PENDING->value,
            PermissionRequestStatus::MANAGER_APPROVED->value,
            PermissionRequestStatus::APPROVED->value,
        ])
            ->whereDate('date', $date)
            ->pluck('employee_id');

        $excused = $accountedFor->merge($onLeave)->merge($onPermission)->flip();

        $holidays = OfficialHoliday::where('status', 'active')
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->get(['branch_id']);

        return $employees->filter(function (Employee $employee) use ($day, $now, $date, $excused, $holidays) {
            if ($excused->has($employee->id)) {
                return false;
            }

            if ($holidays->contains(fn ($h) => empty($h->branch_id) || $h->branch_id == $employee->primary_branch_id)) {
                return false;
            }

            $scheduleDay = $employee->workSchedule?->days?->firstWhere('day_of_week', $day->dayOfWeek);
            if ($scheduleDay?->is_off_day) {
                return false;
            }

            $shift = $scheduleDay?->shift ?? $employee->shift;
            $employee->setRelation('shift', $shift);

            return ! $shift?->start_time
                || Carbon::parse($date . ' ' . Carbon::parse($shift->start_time)->format('H:i:s'), self::TIMEZONE)->lessThanOrEqualTo($now);
        })->values();
    }

    //======================
    /**
     * Today's active employees split by attendance. Anyone on leave, on a rest day or whose
     * shift has not started is in neither list.
     *
     * @return array{present: array<int, int>, absent: array<int, int>}
     */
    public function getTodayEmployeeIds(mixed $branchId = null, mixed $departmentId = null): array
    {
        $today = self::today();

        $present = Employee::where('status', 'active')
            ->when($branchId, fn ($q) => $q->where('primary_branch_id', $branchId))
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->whereIn('id', Attendance::whereDate('date', $today)->whereNotNull('check_in')->select('employee_id'))
            ->pluck('id');

        $absent = $this->getMissingEmployees($today)
            ->when($branchId, fn ($c) => $c->where('primary_branch_id', $branchId))
            ->when($departmentId, fn ($c) => $c->where('department_id', $departmentId))
            ->pluck('id');

        return ['present' => $present->all(), 'absent' => $absent->all()];
    }

    //======================
    /**
     * Whether anyone at all checked in on the date (false usually means nothing was imported yet).
     */
    public function hasCheckIns(string $date): bool
    {
        return Attendance::whereDate('date', $date)->whereNotNull('check_in')
            ->whereHas('employee', fn ($q) => $q->where(fn ($e) => $e->where('is_attendance_exempt', false)->orWhereNull('is_attendance_exempt')))
            ->exists();
    }

    //======================
    /**
     * @return Collection<int, User>
     */
    public function getRecipients(): Collection
    {
        return User::where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('name', self::RECIPIENT_ROLE))
            ->withCount('pushSubscriptions')
            ->get();
    }

    //======================
    /**
     * Notify the HR manager with the employees who did not check in.
     *
     * @return array{missing: int, recipients: Collection<int, User>}
     */
    public function notifyHr(string $date): array
    {
        $missing    = $this->getMissingEmployees($date);
        $recipients = $this->getRecipients();

        if ($missing->isNotEmpty() && $recipients->isNotEmpty()) {
            $this->notificationService->sendTemplateNotification(
                'attendance_missing',
                [
                    'date'     => $date,
                    'count'    => $missing->count(),
                    'names_ar' => $this->namesText($missing, 'ar'),
                    'names_en' => $this->namesText($missing, 'en'),
                ],
                $recipients,
                route('hr.attendances.index', ['missing_date' => $date], false)
            );
        }

        return ['missing' => $missing->count(), 'recipients' => $recipients];
    }

    //======================
    protected function namesText(Collection $employees, string $locale): string
    {
        $names = $employees->take(self::MAX_NAMES)
            ->map(fn (Employee $e) => $e->translate($locale)?->name ?: ($e->name ?: $e->employee_code))
            ->implode($locale === 'ar' ? '، ' : ', ');

        $rest = $employees->count() - self::MAX_NAMES;
        if ($rest > 0) {
            $names .= $locale === 'ar' ? " و{$rest} آخرين" : " and {$rest} more";
        }

        return $names;
    }
}
