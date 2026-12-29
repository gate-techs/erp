<?php

namespace Modules\HR\Services;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\HR\Enums\AttendanceSource;
use Modules\HR\Enums\AttendanceStatus;
use Modules\HR\Enums\LeaveRequestStatus;
use Modules\HR\Enums\LeaveType;
use Modules\HR\Enums\PermissionRequestStatus;
use Modules\HR\Enums\PunchType;
use Modules\HR\Models\Attendance;
use Modules\HR\Models\AttendanceRawLog;
use Modules\HR\Models\Employee;
use Modules\HR\Models\LeaveRequest;
use Modules\HR\Models\OfficialHoliday;
use Modules\HR\Models\PermissionRequest;
use Modules\HR\Models\Shift;
use Modules\HR\Repositories\Contracts\AttendanceRawLogRepositoryInterface;
use Modules\HR\Repositories\Contracts\AttendanceRepositoryInterface;
use Modules\HR\Repositories\Contracts\EmployeeRepositoryInterface;

class AttendanceService
{
    /**
     * Constructor injection for repositories.
     */
    public function __construct(
        protected AttendanceRepositoryInterface $attendanceRepo,
        protected AttendanceRawLogRepositoryInterface $rawLogRepo,
        protected EmployeeRepositoryInterface $employeeRepo
    ) {}

    //==========================================================================
    // 1. Matrix Data for Monthly Grid
    //==========================================================================
    /**
     * Prepare complete matrix data for the Monthly Grid View.
     *
     * @param array $filters
     * @return array
     */
    public function getMonthlyMatrixData(array $filters = []): array
    {
        $year = (int)($filters['year'] ?? now()->year);
        $month = (int)($filters['month'] ?? now()->month);

        $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $endDate = $startDate->copy()->endOfMonth();
        $today = now()->startOfDay();

        // Generate day headers
        $period = CarbonPeriod::create($startDate, $endDate);
        $days = [];
        $arabicDayNames = [
            0 => 'أحد',
            1 => 'إثنين',
            2 => 'ثلاثاء',
            3 => 'أربعاء',
            4 => 'خميس',
            5 => 'جمعة',
            6 => 'سبت',
        ];

        foreach ($period as $date) {
            $days[] = [
                'day'          => $date->day,
                'date'         => $date->format('Y-m-d'),
                'day_of_week'  => $date->dayOfWeek,
                'day_name_ar'  => $arabicDayNames[$date->dayOfWeek],
                'day_name_en'  => $date->format('D'),
                'is_today'     => $date->isToday(),
                'is_future'    => $date->greaterThan($today),
            ];
        }

        // Fetch Official Holidays for this month
        $holidays = OfficialHoliday::where('status', 'active')
            ->where(function ($q) use ($startDate, $endDate, $year) {
                $q->whereBetween('start_date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
                  ->orWhereBetween('end_date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
                  ->orWhere(function ($sub) use ($startDate, $endDate) {
                      $sub->where('start_date', '<=', $startDate->format('Y-m-d'))
                          ->where('end_date', '>=', $endDate->format('Y-m-d'));
                  });
            })
            ->get();

        // Get Employees Query
        $empFilters = array_filter([
            'id'                 => $filters['employee_id'] ?? null,
            'primary_branch_id'  => $filters['branch_id'] ?? null,
            'department_id'      => $filters['department_id'] ?? null,
            'status'             => 'active',
        ]);

        $employees = $this->employeeRepo->getAll($empFilters, [
            'translations',
            'department.translations',
            'primaryBranch',
            'shift.translations',
            'workSchedule.days',
        ]);

        // Optional explicit employee list (an empty list means no employees)
        if (isset($filters['employee_ids'])) {
            $employees = $employees->whereIn('id', (array) $filters['employee_ids'])->values();
        }

        // Get all attendances in this range
        $attendances = $this->attendanceRepo->getBetweenDates(
            $startDate->format('Y-m-d'),
            $endDate->format('Y-m-d'),
            $filters,
            ['employee.translations', 'shift.translations']
        )->groupBy(['employee_id', fn($item) => Carbon::parse($item->date)->format('Y-m-d')]);

        $employeeIds = $employees->pluck('id')->all();
        $monthStartStr = $startDate->format('Y-m-d');
        $monthEndStr   = $endDate->format('Y-m-d');

        // Fetch active (pending / manager_approved / approved) Leave Requests overlapping this month
        $activeLeaveStatuses = [
            LeaveRequestStatus::PENDING->value,
            LeaveRequestStatus::MANAGER_APPROVED->value,
            LeaveRequestStatus::APPROVED->value,
        ];
        $leaveStatusRank = [
            LeaveRequestStatus::APPROVED->value         => 3,
            LeaveRequestStatus::MANAGER_APPROVED->value => 2,
            LeaveRequestStatus::PENDING->value          => 1,
        ];

        $leavesByEmpDate = [];
        if (!empty($employeeIds)) {
            $leaveRequests = LeaveRequest::whereIn('employee_id', $employeeIds)
                ->whereIn('status', $activeLeaveStatuses)
                ->where('start_date', '<=', $monthEndStr)
                ->where('end_date', '>=', $monthStartStr)
                ->get();

            foreach ($leaveRequests as $lr) {
                $lrStart = $lr->start_date->copy()->max($startDate);
                $lrEnd   = $lr->end_date->copy()->min($endDate);
                $lrStatusVal = $lr->status instanceof \BackedEnum ? $lr->status->value : (string) $lr->status;
                $lrRank = $leaveStatusRank[$lrStatusVal] ?? 0;

                foreach (CarbonPeriod::create($lrStart, $lrEnd) as $lrDate) {
                    $dk = $lrDate->format('Y-m-d');
                    $existing = $leavesByEmpDate[$lr->employee_id][$dk] ?? null;
                    $existingRank = $existing
                        ? ($leaveStatusRank[$existing->status instanceof \BackedEnum ? $existing->status->value : (string) $existing->status] ?? 0)
                        : -1;
                    if ($lrRank >= $existingRank) {
                        $leavesByEmpDate[$lr->employee_id][$dk] = $lr;
                    }
                }
            }
        }

        // Fetch active (pending / manager_approved / approved) Permission Requests (Short Leaves) in this month
        $activePermissionStatuses = [
            PermissionRequestStatus::PENDING->value,
            PermissionRequestStatus::MANAGER_APPROVED->value,
            PermissionRequestStatus::APPROVED->value,
        ];

        $permissionsByEmpDate = [];
        if (!empty($employeeIds)) {
            $permissionRequests = PermissionRequest::whereIn('employee_id', $employeeIds)
                ->whereIn('status', $activePermissionStatuses)
                ->whereBetween('date', [$monthStartStr, $monthEndStr])
                ->orderByRaw("FIELD(status, 'approved', 'manager_approved', 'pending')")
                ->get();

            foreach ($permissionRequests as $pr) {
                $dk = $pr->date->format('Y-m-d');
                if (!isset($permissionsByEmpDate[$pr->employee_id][$dk])) {
                    $permissionsByEmpDate[$pr->employee_id][$dk] = $pr;
                }
            }
        }

        // Build Employee Matrix Rows
        $matrixRows = [];
        foreach ($employees as $employee) {
            $rowDays = [];
            $scheduleDays = $employee->workSchedule?->days?->keyBy('day_of_week');

            foreach ($days as $dayInfo) {
                $dateStr = $dayInfo['date'];
                $isFuture = $dayInfo['is_future'];
                $dayOfWeek = $dayInfo['day_of_week'];

                $leaveRequest = $leavesByEmpDate[$employee->id][$dateStr] ?? null;
                $permissionRequest = $permissionsByEmpDate[$employee->id][$dateStr] ?? null;

                $permissionMeta = [
                    'has_permission'   => false,
                    'permission_hours' => null,
                    'permission_label' => null,
                    'permission_title' => null,
                ];
                if ($permissionRequest) {
                    $pHours = (float) $permissionRequest->hours_count;
                    $pHoursText = rtrim(rtrim(number_format($pHours, 2, '.', ''), '0'), '.');
                    $timeRange = ($permissionRequest->from_time && $permissionRequest->to_time)
                        ? ' (' . substr((string) $permissionRequest->from_time, 0, 5) . ' - ' . substr((string) $permissionRequest->to_time, 0, 5) . ')'
                        : '';
                    $pStatusLabel = $permissionRequest->status?->label() ?? '';
                    $permissionMeta = [
                        'has_permission'   => true,
                        'permission_hours' => $pHoursText,
                        'permission_label' => 'PA',
                        'permission_title' => __('Permission Applied') . ' - ' . $pHoursText . 'h' . $timeRange . ($pStatusLabel ? ' [' . $pStatusLabel . ']' : ''),
                    ];
                }

                $leaveTypeVal = $leaveRequest
                    ? ($leaveRequest->leave_type instanceof \BackedEnum ? $leaveRequest->leave_type->value : (string) $leaveRequest->leave_type)
                    : null;
                $isSickLeave = ($leaveTypeVal === LeaveType::SICK->value);

                // 1. Check if Attendance record already exists
                $attendance = $attendances[$employee->id][$dateStr][0] ?? null;

                if ($attendance) {
                    $statusVal = $attendance->status->value;
                    $statusLabel = $attendance->status->label();
                    $statusIcon = $attendance->status->icon();
                    $badgeClass = $attendance->status->badgeClass();

                    // Override Absent / On Leave with Sick Leave (SL) or Leave type when a leave request exists
                    if ($leaveRequest && in_array($statusVal, [AttendanceStatus::ABSENT->value, AttendanceStatus::ON_LEAVE->value], true)) {
                        if ($isSickLeave) {
                            $statusVal = 'sick_leave';
                            $statusLabel = __('Sick Leave') . ' (' . ($leaveRequest->status?->label() ?? '') . ')';
                            $statusIcon = 'SL';
                            $badgeClass = 'bg-label-warning text-warning';
                        } else {
                            $statusVal = AttendanceStatus::ON_LEAVE->value;
                            $statusLabel = ($leaveRequest->leave_type?->label() ?? __('On Leave')) . ' (' . ($leaveRequest->status?->label() ?? '') . ')';
                        }
                    }

                    $rowDays[$dayInfo['day']] = array_merge([
                        'date'          => $dateStr,
                        'status'        => $statusVal,
                        'status_label'  => $statusLabel,
                        'icon'          => $statusIcon,
                        'badge_class'   => $badgeClass,
                        'check_in'      => $attendance->check_in ? Carbon::parse($attendance->check_in)->format('h:i A') : null,
                        'check_out'     => $attendance->check_out ? Carbon::parse($attendance->check_out)->format('h:i A') : null,
                        'work_hours'    => $attendance->total_working_hours,
                        'late_minutes'  => $attendance->late_minutes,
                        'attendance_id' => $attendance->id,
                        'has_record'    => true,
                    ], $permissionMeta);
                    continue;
                }

                // 1b. Check if an active Leave Request exists (shows SL for Sick Leave instead of Absent X)
                if ($leaveRequest) {
                    $leaveStatusText = $leaveRequest->status?->label() ?? '';
                    $rowDays[$dayInfo['day']] = array_merge([
                        'date'          => $dateStr,
                        'status'        => $isSickLeave ? 'sick_leave' : 'on_leave',
                        'status_label'  => ($isSickLeave ? __('Sick Leave') : ($leaveRequest->leave_type?->label() ?? __('On Leave'))) . ($leaveStatusText ? ' (' . $leaveStatusText . ')' : ''),
                        'icon'          => $isSickLeave ? 'SL' : '🚩',
                        'badge_class'   => $isSickLeave ? 'bg-label-warning text-warning' : 'bg-label-info text-info',
                        'check_in'      => null,
                        'check_out'     => null,
                        'work_hours'    => 0,
                        'late_minutes'  => 0,
                        'attendance_id' => null,
                        'has_record'    => false,
                    ], $permissionMeta);
                    continue;
                }

                // 2. If Future date
                if ($isFuture) {
                    $rowDays[$dayInfo['day']] = array_merge([
                        'date'          => $dateStr,
                        'status'        => $permissionRequest ? 'permission' : 'future',
                        'status_label'  => $permissionRequest ? $permissionMeta['permission_title'] : __('Future'),
                        'icon'          => $permissionRequest ? 'PA' : '-',
                        'badge_class'   => $permissionRequest ? 'bg-label-info text-info' : 'bg-light text-muted',
                        'check_in'      => null,
                        'check_out'     => null,
                        'work_hours'    => 0,
                        'late_minutes'  => 0,
                        'attendance_id' => null,
                        'has_record'    => false,
                    ], $permissionMeta);
                    continue;
                }

                // 3. Check for Holiday
                $holiday = $holidays->first(function ($h) use ($dateStr, $employee) {
                    $isDateInRange = $dateStr >= $h->start_date->format('Y-m-d') && $dateStr <= $h->end_date->format('Y-m-d');
                    $isBranchMatch = empty($h->branch_id) || $h->branch_id == $employee->primary_branch_id;
                    return $isDateInRange && $isBranchMatch;
                });

                if ($holiday) {
                    $rowDays[$dayInfo['day']] = array_merge([
                        'date'          => $dateStr,
                        'status'        => 'holiday',
                        'status_label'  => $holiday->name ?? __('Official Holiday'),
                        'icon'          => '⭐',
                        'badge_class'   => 'bg-label-secondary text-secondary',
                        'check_in'      => null,
                        'check_out'     => null,
                        'work_hours'    => 0,
                        'late_minutes'  => 0,
                        'attendance_id' => null,
                        'has_record'    => false,
                    ], $permissionMeta);
                    continue;
                }

                // 4. Check Work Schedule Off Day (Rest day / Weekend)
                $scheduleDay = $scheduleDays[$dayOfWeek] ?? null;
                $isOffDay = $scheduleDay ? (bool)$scheduleDay->is_off_day : in_array($dayOfWeek, [5, 6]); // default Fri, Sat

                if ($isOffDay) {
                    $rowDays[$dayInfo['day']] = array_merge([
                        'date'          => $dateStr,
                        'status'        => 'rest_day',
                        'status_label'  => __('Rest Day'),
                        'icon'          => '⃠',
                        'sub_label'     => __('يوم عطلة'),
                        'badge_class'   => 'bg-label-dark text-muted',
                        'check_in'      => null,
                        'check_out'     => null,
                        'work_hours'    => 0,
                        'late_minutes'  => 0,
                        'attendance_id' => null,
                        'has_record'    => false,
                    ], $permissionMeta);
                    continue;
                }

                // 4b. If a Permission Request (Short Leave) exists on this day without attendance
                if ($permissionRequest) {
                    $rowDays[$dayInfo['day']] = array_merge([
                        'date'          => $dateStr,
                        'status'        => 'permission',
                        'status_label'  => $permissionMeta['permission_title'],
                        'icon'          => 'PA',
                        'badge_class'   => 'bg-label-info text-info',
                        'check_in'      => null,
                        'check_out'     => null,
                        'work_hours'    => 0,
                        'late_minutes'  => 0,
                        'attendance_id' => null,
                        'has_record'    => false,
                    ], $permissionMeta);
                    continue;
                }

                // 5. Default past day without record = Absent
                $rowDays[$dayInfo['day']] = array_merge([
                    'date'          => $dateStr,
                    'status'        => 'absent',
                    'status_label'  => __('Absent'),
                    'icon'          => '✕',
                    'badge_class'   => 'bg-label-danger text-danger',
                    'check_in'      => null,
                    'check_out'     => null,
                    'work_hours'    => 0,
                    'late_minutes'  => 0,
                    'attendance_id' => null,
                    'has_record'    => false,
                ], $permissionMeta);
            }

            // Summary stats for employee row
            $presents = collect($rowDays)->where('status', 'present')->count();
            $lates    = collect($rowDays)->where('status', 'late')->count();
            $absents  = collect($rowDays)->where('status', 'absent')->count();
            $leaves   = collect($rowDays)->whereIn('status', ['on_leave', 'sick_leave'])->count();

            $matrixRows[] = [
                'employee_id'    => $employee->id,
                'employee_name'  => $employee->name,
                'employee_code'  => $employee->employee_code,
                'avatar'         => $employee->avatar,
                'department'     => $employee->department?->name,
                'branch'         => $employee->primaryBranch?->name,
                'days'           => $rowDays,
                'stats'          => [
                    'present' => $presents,
                    'late'    => $lates,
                    'absent'  => $absents,
                    'leave'   => $leaves,
                ],
            ];
        }

        $monthNames = [
            1  => __('January'),
            2  => __('February'),
            3  => __('March'),
            4  => __('April'),
            5  => __('May'),
            6  => __('June'),
            7  => __('July'),
            8  => __('August'),
            9  => __('September'),
            10 => __('October'),
            11 => __('November'),
            12 => __('December'),
        ];

        return [
            'year'        => $year,
            'month'       => $month,
            'month_name'  => $monthNames[$month] ?? Carbon::createFromDate($year, $month, 1)->translatedFormat('F'),
            'days'        => $days,
            'matrix_rows' => $matrixRows,
            'total_count' => count($matrixRows),
        ];
    }

    //==========================================================================
    // 2. Record Punch (Check In / Check Out from Device, Mobile, or Manual Quick)
    //==========================================================================
    /**
     * Record a raw punch and process daily attendance summary.
     *
     * @param array $data
     * @return Attendance
     */
    public function recordPunch(array $data): Attendance
    {
        return DB::transaction(function () use ($data) {
            $employeeId = $data['employee_id'];
            $punchTime = Carbon::parse($data['punch_time'] ?? now());
            $dateStr = $punchTime->format('Y-m-d');
            $timeStr = $punchTime->format('H:i:s');
            $punchType = $data['punch_type'] ?? PunchType::AUTO->value;
            $source = $data['source'] ?? AttendanceSource::MANUAL->value;

            // 1. Create Raw Log
            $rawLog = $this->rawLogRepo->create([
                'employee_id'      => $employeeId,
                'device_user_id'   => $data['device_user_id'] ?? null,
                'punch_time'       => $punchTime,
                'punch_type'       => $punchType,
                'source'           => $source,
                'device_id'        => $data['device_id'] ?? null,
                'latitude'         => $data['latitude'] ?? null,
                'longitude'        => $data['longitude'] ?? null,
                'location_address' => $data['location_address'] ?? null,
                'ip_address'       => $data['ip_address'] ?? request()->ip(),
                'device_info'      => $data['device_info'] ?? request()->userAgent(),
                'snapshot'         => $data['snapshot'] ?? null,
                'is_processed'     => true,
                'created_by'       => Auth::id(),
            ]);

            // 2. Fetch Employee with Shift
            $employee = Employee::with('shift')->findOrFail($employeeId);
            $shift = $employee->shift;

            // 3. Get or initialize today's Attendance
            $attendance = $this->attendanceRepo->findByEmployeeAndDate($employeeId, $dateStr);

            if (!$attendance) {
                $attendance = new Attendance([
                    'employee_id'     => $employeeId,
                    'shift_id'        => $shift?->id,
                    'date'            => $dateStr,
                    'required_hours'  => $shift?->total_hours ?? 8.0,
                    'created_by'      => Auth::id(),
                ]);
            }

            // Determine In / Out times
            if ($punchType === PunchType::CHECK_IN->value || (!$attendance->check_in && $punchType === PunchType::AUTO->value)) {
                $attendance->check_in = $timeStr;
                $attendance->check_in_source = $source;
            } elseif ($punchType === PunchType::CHECK_OUT->value || ($attendance->check_in && $punchType === PunchType::AUTO->value)) {
                $attendance->check_out = $timeStr;
                $attendance->check_out_source = $source;
            }

            // Recalculate working hours & late/early leave
            $this->calculateAttendanceMetrics($attendance, $shift);

            $attendance->save();

            return $attendance;
        });
    }

    //==========================================================================
    // 3. Manual Entry / Adjustment by HR
    //==========================================================================
    /**
     * Save manual attendance directly from Dashboard.
     *
     * @param array $data
     * @return Attendance
     */
    public function saveManualAttendance(array $data): Attendance
    {
        return DB::transaction(function () use ($data) {
            $employee = Employee::with('shift')->findOrFail($data['employee_id']);
            $shift = $employee->shift;
            $date = $data['date'];

            $attendance = $this->attendanceRepo->findByEmployeeAndDate($employee->id, $date);

            if (!$attendance) {
                $attendance = new Attendance([
                    'employee_id'    => $employee->id,
                    'date'           => $date,
                    'shift_id'       => $shift?->id,
                    'required_hours' => $shift?->total_hours ?? 8.0,
                    'created_by'     => Auth::id(),
                ]);
            }

            $attendance->check_in = !empty($data['check_in']) ? Carbon::parse($data['check_in'])->format('H:i:s') : null;
            $attendance->check_out = !empty($data['check_out']) ? Carbon::parse($data['check_out'])->format('H:i:s') : null;
            $attendance->status = $data['status'] ?? AttendanceStatus::PRESENT->value;
            $attendance->check_in_source = AttendanceSource::MANUAL->value;
            $attendance->check_out_source = AttendanceSource::MANUAL->value;
            $attendance->is_manual_adjusted = true;
            $attendance->adjustment_reason = $data['adjustment_reason'] ?? $data['notes'] ?? null;
            $attendance->adjusted_by = Auth::id();

            // Auto calculate if both check in & out exist
            if ($attendance->check_in && $attendance->check_out) {
                $this->calculateAttendanceMetrics($attendance, $shift);
            } else {
                $attendance->total_working_hours = (float)($data['total_working_hours'] ?? 0);
                $attendance->late_minutes = (int)($data['late_minutes'] ?? 0);
                $attendance->early_leave_minutes = (int)($data['early_leave_minutes'] ?? 0);
                $attendance->overtime_minutes = (int)($data['overtime_minutes'] ?? 0);
            }

            $attendance->save();

            return $attendance;
        });
    }

    //==========================================================================
    // 4. Update Existing Attendance Record
    //==========================================================================
    /**
     * Update an attendance record with HR adjustment audit.
     *
     * @param int $id
     * @param array $data
     * @return Attendance
     */
    public function updateAttendance(int $id, array $data): Attendance
    {
        return DB::transaction(function () use ($id, $data) {
            $attendance = Attendance::with(['employee.shift'])->findOrFail($id);
            $shift = $attendance->employee?->shift;

            $attendance->check_in = !empty($data['check_in']) ? Carbon::parse($data['check_in'])->format('H:i:s') : null;
            $attendance->check_out = !empty($data['check_out']) ? Carbon::parse($data['check_out'])->format('H:i:s') : null;
            $attendance->status = $data['status'];
            $attendance->is_manual_adjusted = true;
            $attendance->adjustment_reason = $data['adjustment_reason'] ?? $data['notes'] ?? null;
            $attendance->adjusted_by = Auth::id();

            if ($attendance->check_in && $attendance->check_out) {
                $this->calculateAttendanceMetrics($attendance, $shift);
            } else {
                $attendance->total_working_hours = (float)($data['total_working_hours'] ?? 0);
                $attendance->late_minutes = (int)($data['late_minutes'] ?? 0);
                $attendance->early_leave_minutes = (int)($data['early_leave_minutes'] ?? 0);
                $attendance->overtime_minutes = (int)($data['overtime_minutes'] ?? 0);
            }

            $attendance->save();

            return $attendance;
        });
    }

    //==========================================================================
    // 5. Delete Attendance
    //==========================================================================
    /**
     * Delete an attendance record.
     *
     * @param int $id
     * @return bool
     */
    public function deleteAttendance(int $id): bool
    {
        return $this->attendanceRepo->delete($id);
    }

    //==========================================================================
    // 6. Internal Calculator
    //==========================================================================
    /**
     * Calculate total hours, late minutes, early leave, overtime, and status.
     *
     * @param Attendance $attendance
     * @param Shift|null $shift
     * @return void
     */
    protected function calculateAttendanceMetrics(Attendance &$attendance, ?Shift $shift): void
    {
        if (!$attendance->check_in) {
            return;
        }

        $dateStr = Carbon::parse($attendance->date)->format('Y-m-d');
        $checkInDateTime = Carbon::parse($dateStr . ' ' . $attendance->check_in);

        // 1. Calculate Late Minutes if Shift exists
        if ($shift && $shift->start_time) {
            $shiftStart = Carbon::parse($dateStr . ' ' . $shift->start_time);
            $graceIn = $shift->grace_period_in ?? 15;
            $shiftStartWithGrace = $shiftStart->copy()->addMinutes($graceIn);

            if ($checkInDateTime->greaterThan($shiftStartWithGrace)) {
                $attendance->late_minutes = $shiftStart->diffInMinutes($checkInDateTime);
                $attendance->status = AttendanceStatus::LATE->value;
            } else {
                $attendance->late_minutes = 0;
                $attendance->status = AttendanceStatus::PRESENT->value;
            }
        } else {
            $attendance->late_minutes = 0;
            $attendance->status = AttendanceStatus::PRESENT->value;
        }

        // 2. If Check-out exists, calculate total hours and early leave / overtime
        if ($attendance->check_out) {
            $checkOutDateTime = Carbon::parse($dateStr . ' ' . $attendance->check_out);

            // Overnight shift check
            if ($checkOutDateTime->lessThan($checkInDateTime)) {
                $checkOutDateTime->addDay();
            }

            $diffMinutes = $checkInDateTime->diffInMinutes($checkOutDateTime);
            $attendance->total_working_hours = round($diffMinutes / 60, 2);

            if ($shift && $shift->end_time) {
                $shiftEnd = Carbon::parse($dateStr . ' ' . $shift->end_time);
                if ($shift->is_overnight) {
                    $shiftEnd->addDay();
                }

                $graceOut = $shift->grace_period_out ?? 0;
                $shiftEndWithGrace = $shiftEnd->copy()->subMinutes($graceOut);

                if ($checkOutDateTime->lessThan($shiftEndWithGrace)) {
                    $attendance->early_leave_minutes = $checkOutDateTime->diffInMinutes($shiftEnd);
                } else {
                    $attendance->early_leave_minutes = 0;
                }

                // Overtime calculation
                if ($checkOutDateTime->greaterThan($shiftEnd)) {
                    $attendance->overtime_minutes = $shiftEnd->diffInMinutes($checkOutDateTime);
                } else {
                    $attendance->overtime_minutes = 0;
                }
            }
        }
    }

    //==========================================================================
    // 7. Excel Import Handler
    //==========================================================================
    /**
     * Import attendance records from CSV / Excel file.
     *
     * @param UploadedFile $file
     * @return array
     */
    public function importExcel(UploadedFile $file): array
    {
        $rows = array_map('str_getcsv', file($file->getRealPath()));
        if (empty($rows)) {
            throw new Exception(__('The uploaded file is empty.'));
        }

        // Remove header row
        $header = array_shift($rows);
        $importedCount = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            if (empty(array_filter($row))) {
                continue;
            }

            // Expected columns: employee_code, date, check_in, check_out, status
            $code = trim($row[0] ?? '');
            $date = trim($row[1] ?? '');
            $in   = trim($row[2] ?? '');
            $out  = trim($row[3] ?? '');
            $stat = trim($row[4] ?? AttendanceStatus::PRESENT->value);

            if (!$code || !$date) {
                $errors[] = __('Row :row: Missing employee code or date.', ['row' => $index + 2]);
                continue;
            }

            $employee = Employee::where('employee_code', $code)->first();
            if (!$employee) {
                $errors[] = __('Row :row: Employee code ":code" not found.', ['row' => $index + 2, 'code' => $code]);
                continue;
            }

            try {
                $this->saveManualAttendance([
                    'employee_id' => $employee->id,
                    'date'        => Carbon::parse($date)->format('Y-m-d'),
                    'check_in'    => $in ? Carbon::parse($in)->format('H:i:s') : null,
                    'check_out'   => $out ? Carbon::parse($out)->format('H:i:s') : null,
                    'status'      => $stat ?: AttendanceStatus::PRESENT->value,
                    'notes'       => 'Imported from Excel',
                ]);
                $importedCount++;
            } catch (Exception $e) {
                $errors[] = __('Row :row: Error processing data - :msg', ['row' => $index + 2, 'msg' => $e->getMessage()]);
            }
        }

        return [
            'imported_count' => $importedCount,
            'errors'         => $errors,
        ];
    }

    //==========================================================================
    // 8. Employee Day Attendance Timeline
    //==========================================================================
    /**
     * Get real-time/day timeline progression for an employee.
     *
     * @param int $employeeId
     * @param string|null $date
     * @return array
     */
    public function getEmployeeDayTimeline(int $employeeId, ?string $date = null): array
    {
        $dateStr = $date ? Carbon::parse($date)->format('Y-m-d') : now()->format('Y-m-d');
        $targetDate = Carbon::parse($dateStr);
        $isToday = $targetDate->isToday();

        $employee = Employee::with(['shift.translations', 'department.translations', 'primaryBranch'])
            ->find($employeeId);

        if (!$employee) {
            throw new Exception(__('Employee not found.'));
        }

        $attendance = Attendance::where('employee_id', $employeeId)
            ->whereDate('date', $dateStr)
            ->first();

        $shift = $employee->shift;
        $shiftStart = $shift?->start_time ? Carbon::parse($dateStr . ' ' . $shift->start_time) : null;
        $shiftEnd = $shift?->end_time ? Carbon::parse($dateStr . ' ' . $shift->end_time) : null;
        if ($shift && $shift->is_overnight && $shiftEnd && $shiftStart && $shiftEnd->lessThan($shiftStart)) {
            $shiftEnd->addDay();
        }

        $checkInTime = $attendance?->check_in ? Carbon::parse($dateStr . ' ' . $attendance->check_in) : null;
        $checkOutTime = $attendance?->check_out ? Carbon::parse($dateStr . ' ' . $attendance->check_out) : null;

        $hasCheckIn = !empty($checkInTime);
        $hasCheckOut = !empty($checkOutTime);

        // Progress status calculation
        // States: 'not_started', 'in_progress', 'completed'
        $progressState = 'not_started';
        $statusBadge = __('Not Started Yet');
        $statusBadgeColor = 'secondary';
        $progressPercent = 0;

        if ($hasCheckIn && $hasCheckOut) {
            $progressState = 'completed';
            $statusBadge = __('Completed ✓');
            $statusBadgeColor = 'success';
            $progressPercent = 100;
        } elseif ($hasCheckIn) {
            $progressState = 'in_progress';
            $statusBadge = __('Shift in Progress');
            $statusBadgeColor = 'primary';
            $progressPercent = 50;

            // Calculate dynamic progress if today and shift exists
            if ($isToday && $shiftStart && $shiftEnd) {
                $now = now();
                if ($now->greaterThanOrEqualTo($shiftEnd)) {
                    $progressPercent = 90;
                } elseif ($now->greaterThan($shiftStart)) {
                    $totalShiftMinutes = max(1, $shiftStart->diffInMinutes($shiftEnd));
                    $elapsedMinutes = $shiftStart->diffInMinutes($now);
                    $calcPct = round(($elapsedMinutes / $totalShiftMinutes) * 100);
                    $progressPercent = min(90, max(20, $calcPct));
                } else {
                    $progressPercent = 25;
                }
            }
        }

        return [
            'employee' => [
                'id'          => $employee->id,
                'name'        => $employee->name,
                'code'        => $employee->employee_code,
                'avatar_url'  => $employee->avatar ? asset('storage/' . $employee->avatar) : null,
                'department'  => $employee->department?->name ?? '-',
                'branch'      => $employee->primaryBranch?->name ?? '-',
                'shift_name'  => $shift?->name ?? __('Standard Shift'),
                'shift_start' => $shiftStart ? $shiftStart->format('h:i A') : null,
                'shift_end'   => $shiftEnd ? $shiftEnd->format('h:i A') : null,
            ],
            'date'                  => $dateStr,
            'is_today'              => $isToday,
            'has_attendance'        => !empty($attendance),
            'has_check_in'          => $hasCheckIn,
            'has_check_out'         => $hasCheckOut,
            'check_in_formatted'    => $checkInTime ? $checkInTime->format('h:i A') : null,
            'check_out_formatted'   => $checkOutTime ? $checkOutTime->format('h:i A') : null,
            'progress_state'        => $progressState,
            'progress_percent'      => $progressPercent,
            'status_badge'          => $statusBadge,
            'status_badge_color'    => $statusBadgeColor,
            'attendance_status'     => $attendance?->status?->value ?? ($hasCheckIn ? 'present' : 'absent'),
            'attendance_status_lbl' => $attendance?->status?->label() ?? ($hasCheckIn ? __('حاضر') : __('غائب / لم يسجل')),
            'total_working_hours'   => $attendance?->total_working_hours ?? 0,
            'late_minutes'          => $attendance?->late_minutes ?? 0,
            'early_leave_minutes'   => $attendance?->early_leave_minutes ?? 0,
        ];
    }

    //==========================================================================
    // 8. Auto-Mark Attendance-Exempt Employees Present
    //==========================================================================
    /**
     * Automatically mark active attendance-exempt employees as Present for a date or date range.
     * Skips official holidays, work schedule off-days, dates before hire_date,
     * and any day that already has an attendance record (so HR manual overrides are preserved).
     *
     * @param string|null $date     Single date (Y-m-d), defaults to today
     * @param string|null $fromDate Optional range start (Y-m-d)
     * @param string|null $toDate   Optional range end (Y-m-d)
     * @return array{created: int, skipped_existing: int, skipped_holiday: int, skipped_off_day: int, skipped_not_hired: int, employees_count: int}
     */
    public function markExemptEmployeesPresent(?string $date = null, ?string $fromDate = null, ?string $toDate = null): array
    {
        $start = $fromDate ? Carbon::parse($fromDate)->startOfDay() : ($date ? Carbon::parse($date)->startOfDay() : now()->startOfDay());
        $end   = $toDate ? Carbon::parse($toDate)->startOfDay() : $start->copy();

        if ($end->lessThan($start)) {
            [$start, $end] = [$end, $start];
        }

        $period = CarbonPeriod::create($start, $end);

        // Fetch active attendance-exempt employees
        $employees = Employee::with(['shift', 'workSchedule.days.shift'])
            ->where('status', 'active')
            ->where('is_attendance_exempt', true)
            ->get();

        $summary = [
            'created'           => 0,
            'updated'           => 0,
            'skipped_existing'  => 0,
            'skipped_holiday'   => 0,
            'skipped_off_day'   => 0,
            'skipped_not_hired' => 0,
            'employees_count'   => $employees->count(),
        ];

        if ($employees->isEmpty()) {
            return $summary;
        }

        // Fetch Official Holidays overlapping this range
        $holidays = OfficialHoliday::where('status', 'active')
            ->where(function ($q) use ($start, $end) {
                $startStr = $start->toDateString();
                $endStr   = $end->toDateString();
                $q->whereBetween('start_date', [$startStr, $endStr])
                  ->orWhereBetween('end_date', [$startStr, $endStr])
                  ->orWhere(function ($sub) use ($startStr, $endStr) {
                      $sub->where('start_date', '<=', $startStr)
                          ->where('end_date', '>=', $endStr);
                  });
            })
            ->get();

        // Preload existing attendance records (including soft-deleted to respect unique constraint)
        $existingRecords = Attendance::withTrashed()
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->keyBy(fn ($a) => $a->employee_id . '|' . Carbon::parse($a->date)->toDateString());

        foreach ($period as $currentDate) {
            $dateStr   = $currentDate->toDateString();
            $dayOfWeek = $currentDate->dayOfWeek;

            foreach ($employees as $employee) {
                // 1. Skip if date is before employee's hire date
                if ($employee->hire_date && $currentDate->lessThan($employee->hire_date->copy()->startOfDay())) {
                    $summary['skipped_not_hired']++;
                    continue;
                }

                // 2. Check existing attendance record (preserve HR manual edits, leaves, and real punches;
                //    convert auto/blank 'absent' records with no punch to Present for exempt employees)
                $recordKey = $employee->id . '|' . $dateStr;
                $existingRecord = $existingRecords->get($recordKey);
                if ($existingRecord) {
                    $existingStatus = $existingRecord->status instanceof \BackedEnum
                        ? $existingRecord->status->value
                        : (string) $existingRecord->status;
                    $canConvertAbsent = !$existingRecord->trashed()
                        && $existingStatus === AttendanceStatus::ABSENT->value
                        && empty($existingRecord->check_in)
                        && empty($existingRecord->check_out)
                        && !$existingRecord->is_manual_adjusted;

                    if (!$canConvertAbsent) {
                        $summary['skipped_existing']++;
                        continue;
                    }
                }

                // 3. Skip if Official Holiday applies to this employee's branch
                $isHoliday = $holidays->contains(function ($h) use ($dateStr, $employee) {
                    $inRange     = $dateStr >= $h->start_date->format('Y-m-d') && $dateStr <= $h->end_date->format('Y-m-d');
                    $branchMatch = empty($h->branch_id) || $h->branch_id == $employee->primary_branch_id;
                    return $inRange && $branchMatch;
                });

                if ($isHoliday) {
                    $summary['skipped_holiday']++;
                    continue;
                }

                // 4. Skip if Rest Day / Off Day in employee's work schedule
                $scheduleDays = $employee->workSchedule?->days?->keyBy('day_of_week');
                $scheduleDay  = $scheduleDays[$dayOfWeek] ?? null;
                $isOffDay     = $scheduleDay ? (bool) $scheduleDay->is_off_day : in_array($dayOfWeek, [5, 6]);

                if ($isOffDay) {
                    $summary['skipped_off_day']++;
                    continue;
                }

                // 5. Resolve Shift & Working Hours (default 06:45 - 13:45 / 7h for exempt staff without shift)
                $shift         = $scheduleDay?->shift ?? $employee->shift;
                $checkIn       = $shift?->start_time ?? '06:45:00';
                $checkOut      = $shift?->end_time ?? '13:45:00';
                $requiredHours = (float) ($shift?->total_hours ?? $employee->daily_working_hours ?? 7.0);

                $payload = [
                    'shift_id'            => $shift?->id,
                    'check_in'            => $checkIn,
                    'check_out'           => $checkOut,
                    'total_working_hours' => $requiredHours,
                    'required_hours'      => $requiredHours,
                    'late_minutes'        => 0,
                    'early_leave_minutes' => 0,
                    'overtime_minutes'    => 0,
                    'status'              => AttendanceStatus::PRESENT->value,
                    'check_in_source'     => AttendanceSource::AUTO_EXEMPT->value,
                    'check_out_source'    => AttendanceSource::AUTO_EXEMPT->value,
                    'is_manual_adjusted'  => false,
                    'adjustment_reason'   => __('Auto-marked present (Attendance Exempt)'),
                ];

                if ($existingRecord) {
                    $existingRecord->update($payload);
                    $summary['updated']++;
                } else {
                    $created = Attendance::create(array_merge($payload, [
                        'employee_id' => $employee->id,
                        'date'        => $dateStr,
                        'created_by'  => Auth::id(),
                    ]));
                    $existingRecords->put($recordKey, $created);
                    $summary['created']++;
                }
            }
        }

        return $summary;
    }
}

