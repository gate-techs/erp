@extends('layouts/contentNavbarLayout')

@section('title', __('Attendance & Time Tracking Report'))

@section('content')

    <!-- Page Header & Action Buttons -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-3">
        <div>
            <h4 class="report-page-title fw-bold py-1 mb-0">
                <span class="text-muted fw-light">{{ __('HR') }} / {{ __('Reports') }} /</span> 
                @if($reportType === 'detailed')
                    {{ __('Detailed Attendance Report') }}
                @elseif($reportType === 'monthly_summary')
                    {{ __('Monthly Attendance Summary (Timesheet)') }}
                @elseif($reportType === 'lateness')
                    {{ __('Lateness & Early Leave Report') }}
                @elseif($reportType === 'absenteeism')
                    {{ __('Unexcused Absence Report') }}
                @else
                    {{ __('Daily Attendance Report') }}
                @endif
            </h4>
        </div>

        <div class="report-actions d-flex align-items-center gap-2">
            <!-- Column Selector Dropdown -->
            <div class="dropdown">
                <button class="btn btn-outline-secondary dropdown-toggle" type="button" id="columnSelectorDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                    <i class="bx bx-columns me-1"></i> {{ __('Customize Columns') }}
                </button>
                <div class="dropdown-menu dropdown-menu-end p-3 shadow-lg" style="min-width: 280px; max-height: 400px; overflow-y: auto;" aria-labelledby="columnSelectorDropdown">
                    <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                        <span class="fw-bold text-dark small">{{ __('Visible Columns in Table & Print') }}</span>
                    </div>
                    <form id="columnsForm" method="GET" action="{{ route('hr.reports.attendance.index') }}">
                        <!-- Preserve current filter inputs -->
                        @foreach(request()->except(['columns', 'page']) as $k => $v)
                            @if(is_array($v))
                                @foreach($v as $subV)
                                    <input type="hidden" name="{{ $k }}[]" value="{{ $subV }}">
                                @endforeach
                            @else
                                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                            @endif
                        @endforeach

                        <div class="vstack gap-2">
                            @foreach($availableColumns as $colKey => $colDef)
                                <div class="form-check form-switch mb-1">
                                    <input class="form-check-input col-toggle-checkbox" type="checkbox" name="columns[]" value="{{ $colKey }}" id="col_{{ $colKey }}" {{ !empty($selectedColumns[$colKey]) ? 'checked' : '' }}>
                                    <label class="form-check-label small" for="col_{{ $colKey }}">
                                        {{ $colDef['label'] }}
                                    </label>
                                </div>
                            @endforeach
                        </div>

                        <div class="d-grid gap-2 mt-3 pt-2 border-top">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="bx bx-check me-1"></i> {{ __('Apply Columns') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Export CSV / Excel Button -->
            @can('hr.reports.attendance.export')
            <a href="{{ route('hr.reports.attendance.export', request()->all()) }}" class="btn btn-label-success">
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
            @endcan

            <!-- Smart Split Print Button -->
            @can('hr.reports.attendance.print')
            <div class="btn-group">
                <a href="{{ route('hr.reports.attendance.print', request()->all()) }}" target="_blank" class="btn btn-primary">
                    <i class="bx bx-printer me-1"></i> {{ __('Print Report') }}
                </a>
                <button type="button" class="btn btn-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="visually-hidden">{{ __('Template Options') }}</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow">
                    <li><h6 class="dropdown-header text-uppercase small">{{ __('Select Print Template:') }}</h6></li>
                    @forelse($printTemplates as $tpl)
                        <li>
                            <a class="dropdown-item d-flex align-items-center justify-content-between py-2" target="_blank" 
                               href="{{ route('hr.reports.attendance.print', array_merge(request()->all(), ['template_id' => $tpl->id])) }}">
                                <span>
                                    <i class="bx bx-file me-2 text-primary"></i> {{ $tpl->display_name }}
                                    <small class="text-muted d-block ps-4">({{ $tpl->page_size }} - {{ ucfirst($tpl->orientation) }})</small>
                                </span>
                                @if($tpl->is_default)
                                    <span class="badge bg-label-primary small">{{ __('Default') }}</span>
                                @endif
                            </a>
                        </li>
                    @empty
                        <li><span class="dropdown-item text-muted">{{ __('No active templates') }}</span></li>
                    @endforelse
                </ul>
            </div>
            @endcan
        </div>
    </div>

    <!-- 4 Sub-Reports Navigation Tabs -->
    <div class="nav-align-top mb-4">
        <ul class="nav nav-pills report-type-tabs gap-2">
            <li class="nav-item">
                <a class="nav-link {{ $reportType === 'daily' ? 'active' : '' }}" 
                   href="{{ route('hr.reports.attendance.index', array_merge(request()->except(['page', 'columns']), ['report_type' => 'daily'])) }}">
                    <i class="bx bx-calendar-event me-1"></i> {{ __('Daily Attendance Report') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $reportType === 'monthly_summary' ? 'active' : '' }}" 
                   href="{{ route('hr.reports.attendance.index', array_merge(request()->except(['page', 'columns']), ['report_type' => 'monthly_summary'])) }}">
                    <i class="bx bx-spreadsheet me-1"></i> {{ __('Monthly Attendance Summary (Timesheet)') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $reportType === 'lateness' ? 'active' : '' }}" 
                   href="{{ route('hr.reports.attendance.index', array_merge(request()->except(['page', 'columns']), ['report_type' => 'lateness'])) }}">
                    <i class="bx bx-time-five me-1"></i> {{ __('Lateness & Early Leave Report') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $reportType === 'absenteeism' ? 'active' : '' }}" 
                   href="{{ route('hr.reports.attendance.index', array_merge(request()->except(['page', 'columns']), ['report_type' => 'absenteeism'])) }}">
                    <i class="bx bx-user-x me-1"></i> {{ __('Unexcused Absence Report') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $reportType === 'detailed' ? 'active' : '' }}" 
                   href="{{ route('hr.reports.attendance.index', array_merge(request()->except(['page', 'columns']), ['report_type' => 'detailed'])) }}">
                    <i class="bx bx-grid-alt me-1"></i> {{ __('Detailed Attendance Report') }}
                </a>
            </li>
        </ul>
    </div>

    <!-- Advanced Filter Card -->
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-header report-filter-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h6 class="m-0 fw-bold text-dark d-flex align-items-center gap-2 text-nowrap">
                <i class="bx bx-filter-alt text-primary"></i> {{ __('Comprehensive Report Filters') }}
            </h6>

            <!-- Quick Date Presets -->
            @php
                $todayDate = now()->format('Y-m-d');
                $yesterdayDate = now()->subDay()->format('Y-m-d');
                $startOfWeek = now()->startOfWeek(\Carbon\Carbon::SATURDAY)->format('Y-m-d');
                $startOfMonth = now()->startOfMonth()->format('Y-m-d');
                $startOfLastMonth = now()->subMonth()->startOfMonth()->format('Y-m-d');
                $endOfLastMonth = now()->subMonth()->endOfMonth()->format('Y-m-d');

                $curStart = request('start_date', ($reportType === 'daily' ? $todayDate : $startOfMonth));
                $curEnd = request('end_date', $todayDate);

                $isToday = ($curStart === $todayDate && $curEnd === $todayDate);
                $isYesterday = ($curStart === $yesterdayDate && $curEnd === $yesterdayDate);
                $isThisWeek = ($curStart === $startOfWeek && $curEnd === $todayDate);
                $isThisMonth = ($curStart === $startOfMonth && $curEnd === $todayDate);
                $isLastMonth = ($curStart === $startOfLastMonth && $curEnd === $endOfLastMonth);
            @endphp
            <div class="btn-group btn-group-sm date-presets" role="group">
                <button type="button" class="btn btn-outline-primary {{ $isToday ? 'active' : '' }}" onclick="setDatePreset('today')">{{ __('Today') }}</button>
                <button type="button" class="btn btn-outline-primary {{ $isYesterday ? 'active' : '' }}" onclick="setDatePreset('yesterday')">{{ __('Yesterday') }}</button>
                <button type="button" class="btn btn-outline-primary {{ $isThisWeek ? 'active' : '' }}" onclick="setDatePreset('this_week')">{{ __('This Week') }}</button>
                <button type="button" class="btn btn-outline-primary {{ $isThisMonth ? 'active' : '' }}" onclick="setDatePreset('this_month')">{{ __('This Month') }}</button>
                <button type="button" class="btn btn-outline-primary {{ $isLastMonth ? 'active' : '' }}" onclick="setDatePreset('last_month')">{{ __('الشهر السابق') }}</button>
            </div>
        </div>

        <div class="card-body pt-3">
            <form id="attendanceFilterForm" method="GET" action="{{ route('hr.reports.attendance.index') }}">
                <input type="hidden" name="report_type" value="{{ $reportType }}">
                
                <!-- Preserve currently selected columns in the filter form -->
                @foreach($availableColumns as $colKey => $colDef)
                    @if(!empty($selectedColumns[$colKey]))
                        <input type="hidden" name="columns[]" value="{{ $colKey }}">
                    @endif
                @endforeach

                <div class="row g-3">
                    <!-- Date From -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('From Date') }}</label>
                        <div class="input-group input-group-merge">
                            <span class="input-group-text"><i class="bx bx-calendar"></i></span>
                            <input type="text" id="start_date" name="start_date" class="form-control js-flatpickr-date" 
                                   value="{{ request('start_date', ($reportType === 'daily' ? now()->format('Y-m-d') : now()->startOfMonth()->format('Y-m-d'))) }}" placeholder="YYYY-MM-DD">
                        </div>
                    </div>

                    <!-- Date To -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('To Date') }}</label>
                        <div class="input-group input-group-merge">
                            <span class="input-group-text"><i class="bx bx-calendar"></i></span>
                            <input type="text" id="end_date" name="end_date" class="form-control js-flatpickr-date" 
                                   value="{{ request('end_date', now()->format('Y-m-d')) }}" placeholder="YYYY-MM-DD">
                        </div>
                    </div>

                    <!-- Department -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('Department') }}</label>
                        <select name="department_id" class="form-select select2">
                            <option value="">{{ __('All Departments') }}</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" {{ request('department_id') == $dept->id ? 'selected' : '' }}>
                                    {{ $dept->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Branch -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('Branch') }}</label>
                        <select name="branch_id" class="form-select select2">
                            <option value="">{{ __('All Branches') }}</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}" {{ request('branch_id') == $branch->id ? 'selected' : '' }}>
                                    {{ $branch->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Shift -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('Shift') }}</label>
                        <select name="shift_id" class="form-select select2">
                            <option value="">{{ __('All Shifts') }}</option>
                            @foreach($shifts as $sh)
                                <option value="{{ $sh->id }}" {{ request('shift_id') == $sh->id ? 'selected' : '' }}>
                                    {{ $sh->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Employee -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('Employee') }}</label>
                        <select name="employee_id" class="form-select select2">
                            <option value="">{{ __('All Employees') }}</option>
                            @foreach($employees as $emp)
                                <option value="{{ $emp->id }}" {{ request('employee_id') == $emp->id ? 'selected' : '' }}>
                                    {{ $emp->employee_code }} - {{ $emp->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    @if($reportType !== 'lateness' && $reportType !== 'absenteeism')
                        <!-- Status -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('Attendance Status') }}</label>
                            <select name="status" class="form-select select2">
                                <option value="">{{ __('All Statuses') }}</option>
                                @foreach($statuses as $st)
                                    <option value="{{ $st->value }}" {{ request('status') == $st->value ? 'selected' : '' }}>
                                        {{ $st->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <!-- Per Page -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('Records Per Page') }}</label>
                        <select name="per_page" class="form-select">
                            <option value="15" {{ request('per_page') == 15 ? 'selected' : '' }}>15</option>
                            <option value="25" {{ request('per_page', 25) == 25 ? 'selected' : '' }}>25</option>
                            <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>50</option>
                            <option value="100" {{ request('per_page') == 100 ? 'selected' : '' }}>100</option>
                            <option value="250" {{ request('per_page') == 250 ? 'selected' : '' }}>250</option>
                        </select>
                    </div>

                    <!-- Filter Action Buttons -->
                    <div class="col-12 report-filter-actions d-flex justify-content-end gap-2 pt-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bx bx-search me-1"></i> {{ __('Update Report') }}
                        </button>
                        <a href="{{ route('hr.reports.attendance.index', ['report_type' => $reportType]) }}" class="btn btn-label-secondary">
                            <i class="bx bx-reset me-1"></i> {{ __('Reset') }}
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @if($reportType === 'detailed' && !empty($matrixData))
        <style>
            .attendance-matrix-scroll-box {
                overflow-x: auto;
                border: 1px solid var(--bs-border-color, #e2e8f0);
                border-radius: 0.5rem;
                background: var(--bs-paper-bg, #fff);
            }
            table.matrix-attendance-table {
                width: 100%;
                border-collapse: separate;
                border-spacing: 0;
                font-size: 12px;
            }
            table.matrix-attendance-table th,
            table.matrix-attendance-table td {
                border-bottom: 1px solid var(--bs-border-color, #e2e8f0);
                border-inline-end: 1px solid var(--bs-border-color, #f1f5f9);
                padding: 6px 4px;
                text-align: center;
                vertical-align: middle;
            }
            table.matrix-attendance-table thead th {
                background: var(--bs-tertiary-bg, #f8fafc);
                font-weight: 700;
                color: var(--bs-heading-color, #334155);
            }
            table.matrix-attendance-table th.col-sticky-emp,
            table.matrix-attendance-table td.col-sticky-emp {
                position: sticky;
                inset-inline-start: 0;
                z-index: 2;
                background: var(--bs-paper-bg, #fff);
                min-width: 240px;
                max-width: 260px;
                text-align: start;
                padding: 8px 12px;
                border-inline-end: 2px solid var(--bs-border-color, #cbd5e1);
            }
            table.matrix-attendance-table thead th.col-sticky-emp {
                z-index: 3;
                background: var(--bs-tertiary-bg, #f8fafc);
            }
            table.matrix-attendance-table th.col-matrix-day,
            table.matrix-attendance-table td.col-matrix-day {
                min-width: 68px;
            }
            table.matrix-attendance-table th.today-highlight {
                background: #fef3c7 !important;
                color: #92400e !important;
            }
            [data-bs-theme="dark"] table.matrix-attendance-table thead th,
            [data-bs-theme="dark"] table.matrix-attendance-table thead th.col-sticky-emp {
                background: #232836 !important;
                color: #e2e8f0 !important;
            }
            [data-bs-theme="dark"] table.matrix-attendance-table th.today-highlight {
                background: rgba(245, 158, 11, 0.2) !important;
                color: #fbbf24 !important;
            }
            .emp-card-layout {
                display: flex;
                align-items: center;
                gap: 8px;
            }
            .emp-avatar-badge {
                width: 32px;
                height: 32px;
                border-radius: 50%;
                background: var(--bs-secondary-bg, #e2e8f0);
                color: var(--bs-heading-color, #334155);
                font-weight: 700;
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
                font-size: 12px;
            }
            .emp-card-name {
                font-weight: 600;
                color: var(--bs-heading-color, #1e293b);
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .emp-card-sub {
                font-size: 11px;
                color: var(--bs-secondary-color, #64748b);
            }
            .sym-present-check { color: #16a34a; font-weight: 700; font-size: 14px; }
            .sym-absent-cross { color: #dc2626; font-weight: 700; font-size: 13px; }
            .sym-restday-box { color: #94a3b8; font-size: 10px; line-height: 1.1; }
            .sym-future-dash { color: var(--bs-secondary-color, #cbd5e1); }
            .cell-times {
                display: flex;
                flex-direction: column;
                gap: 1px;
                margin-top: 2px;
                font-size: 10px;
                line-height: 1.15;
                white-space: nowrap;
            }
            .cell-time-in { color: #15803d; font-weight: 600; }
            .cell-time-out { color: #1d4ed8; font-weight: 600; }
            [data-bs-theme="dark"] .cell-time-in { color: #34d399; }
            [data-bs-theme="dark"] .cell-time-out { color: #60a5fa; }
        </style>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h6 class="m-0 fw-bold text-success d-flex align-items-center gap-2">
                    <i class="bx bx-calendar"></i>
                    {{ __('تقرير الحضور') }} : {{ $matrixData['month_name'] }} {{ $matrixData['year'] }}
                </h6>
                <div class="d-flex flex-wrap align-items-center gap-3 small text-muted">
                    <span><span class="sym-present-check">✓</span> {{ __('حاضر') }}</span>
                    <span><span class="sym-absent-cross">✕</span> {{ __('غائب') }}</span>
                    <span>½ {{ __('نصف يوم') }}</span>
                    <span>🚩 {{ __('إجازة') }}</span>
                    <span>⭐ {{ __('عطلة') }}</span>
                    <span>⃠ {{ __('يوم عطلة') }}</span>
                    <span>🕒 {{ __('متأخر') }}</span>
                </div>
            </div>

            <div class="card-body p-2">
                <div class="attendance-matrix-scroll-box">
                    <table class="matrix-attendance-table">
                        <thead>
                            <tr>
                                <th class="col-sticky-emp">{{ __('Employee') }}</th>
                                @foreach ($matrixData['days'] as $d)
                                    <th class="col-matrix-day {{ $d['is_today'] ? 'today-highlight' : '' }}">
                                        {{ $d['day'] }}
                                    </th>
                                @endforeach
                            </tr>
                            <tr>
                                <th class="col-sticky-emp" style="font-size: 11px; color: #64748b; font-weight: 500;">
                                    {{ __('الحضور / الغياب / القسم') }}
                                </th>
                                @foreach ($matrixData['days'] as $d)
                                    <th class="col-matrix-day {{ $d['is_today'] ? 'today-highlight' : '' }}">
                                        {{ app()->getLocale() === 'ar' ? $d['day_name_ar'] : $d['day_name_en'] }}
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($matrixData['matrix_rows'] as $row)
                                @php
                                    $presentCount = 0;
                                    $absentCount = 0;
                                    foreach ($row['days'] as $dayCell) {
                                        $st = $dayCell['status'] ?? 'future';
                                        if (in_array($st, ['present', 'late', 'half_day'], true)) {
                                            $presentCount++;
                                        } elseif ($st === 'absent') {
                                            $absentCount++;
                                        }
                                    }
                                @endphp
                                <tr>
                                    <td class="col-sticky-emp">
                                        <div class="emp-card-layout">
                                            <div class="emp-avatar-badge">
                                                @if ($row['avatar'])
                                                    <img src="{{ asset('storage/' . $row['avatar']) }}" alt="Avatar" style="width: 100%; height: 100%; border-radius: 50%; object-fit: cover;">
                                                @else
                                                    {{ strtoupper(mb_substr($row['employee_name'], 0, 1)) }}
                                                @endif
                                            </div>
                                            <div class="emp-card-info" style="overflow: hidden; flex: 1;">
                                                <div class="d-flex align-items-center justify-content-between gap-1">
                                                    <div class="emp-card-name" title="{{ $row['employee_name'] }}">
                                                        {{ $row['employee_name'] }}
                                                    </div>
                                                    <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                                        <span class="badge bg-label-success" style="font-size: 10px; padding: 2px 5px;" title="{{ __('أيام الحضور') }}">{{ __('ح') }}: {{ $presentCount }}</span>
                                                        <span class="badge bg-label-danger" style="font-size: 10px; padding: 2px 5px;" title="{{ __('أيام الغياب') }}">{{ __('غ') }}: {{ $absentCount }}</span>
                                                    </div>
                                                </div>
                                                <div class="emp-card-sub">
                                                    {{ $row['employee_code'] }} • {{ $row['department'] ?? '-' }}
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    @foreach ($matrixData['days'] as $d)
                                        @php
                                            $cell = $row['days'][$d['day']] ?? null;
                                            $status = $cell['status'] ?? 'future';
                                            $isToday = $d['is_today'];
                                            $checkIn = $cell['check_in'] ?? null;
                                            $checkOut = $cell['check_out'] ?? null;
                                        @endphp
                                        <td class="col-matrix-day {{ $isToday ? 'bg-warning-subtle' : '' }}">
                                            @if ($status === 'present')
                                                <span class="sym-present-check">✓</span>
                                            @elseif ($status === 'absent')
                                                <span class="sym-absent-cross">✕</span>
                                            @elseif ($status === 'rest_day')
                                                <div class="sym-restday-box">
                                                    <span class="ico">⃠</span>
                                                    <span class="txt d-block">{{ __('يوم عطلة') }}</span>
                                                </div>
                                            @elseif ($status === 'holiday')
                                                <span class="sym-holiday-star">⭐</span>
                                            @elseif ($status === 'late')
                                                <span class="sym-late-clock">🕒</span>
                                            @elseif ($status === 'half_day')
                                                <span class="sym-half-day">½</span>
                                            @elseif ($status === 'on_leave')
                                                <span class="sym-leave-flag">🚩</span>
                                            @else
                                                <span class="sym-future-dash">-</span>
                                            @endif

                                            @if ($checkIn || $checkOut)
                                                <div class="cell-times">
                                                    @if ($checkIn)
                                                        <span class="cell-time-in" title="{{ __('وقت الحضور') }}">{{ $checkIn }}</span>
                                                    @endif
                                                    @if ($checkOut)
                                                        <span class="cell-time-out" title="{{ __('وقت الانصراف') }}">{{ $checkOut }}</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($matrixData['days']) + 1 }}" class="text-center py-5 text-muted">
                                        <i class="bx bx-user-x fs-1 mb-2 text-secondary d-block"></i>
                                        <p class="mb-0">{{ __('لا توجد سجلات مطابقة للفلاتر المحددة.') }}</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @else
    <!-- Report Data Table Card -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between">
            <h6 class="m-0 fw-bold text-dark d-flex align-items-center gap-2">
                <i class="bx bx-table text-primary"></i> {{ __('Report Data & Records') }}
                <span class="badge bg-label-secondary rounded-pill small">{{ $attendances->total() }} {{ __('Record') }}</span>
            </h6>
        </div>

        @php
            $formatMinutes = function ($mins, $prefix = '') {
                $mins = (int) $mins;
                $h = intdiv($mins, 60);
                $m = $mins % 60;
                return $prefix . $h . ':' . str_pad((string) $m, 2, '0', STR_PAD_LEFT);
            };
        @endphp
        <div class="table-responsive text-nowrap">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        @foreach($availableColumns as $colKey => $colDef)
                            @if(!empty($selectedColumns[$colKey]))
                                <th class="{{ $colDef['class'] }}" style="width: {{ $colDef['width'] }};">{{ $colDef['label'] }}</th>
                            @endif
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @if($reportType === 'monthly_summary')
                        {{-- Monthly Summary (Timesheet) Rows --}}
                        @forelse($attendances as $index => $row)
                            <tr>
                                @if(!empty($selectedColumns['index']))
                                    <td class="text-center text-muted small">{{ $attendances->firstItem() + $index }}</td>
                                @endif
                                @if(!empty($selectedColumns['code']))
                                    <td><span class="badge bg-label-dark font-monospace">{{ $row->employee->employee_code ?? '-' }}</span></td>
                                @endif
                                @if(!empty($selectedColumns['employee']))
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="avatar avatar-xs">
                                                <span class="avatar-initial rounded-circle bg-label-primary font-weight-bold">
                                                    {{ mb_substr($row->employee->name ?? 'U', 0, 1) }}
                                                </span>
                                            </div>
                                            <span class="fw-bold text-dark">{{ $row->employee->name ?? '-' }}</span>
                                        </div>
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['department']))
                                    <td>{{ $row->employee->department->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['branch']))
                                    <td>{{ $row->employee->primaryBranch->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['scheduled_days']))
                                    <td class="text-center fw-bold">{{ $row->scheduled_days }}</td>
                                @endif
                                @if(!empty($selectedColumns['present_days']))
                                    <td class="text-center text-success fw-bold">{{ $row->present_days }}</td>
                                @endif
                                @if(!empty($selectedColumns['absent_days']))
                                    <td class="text-center text-danger fw-bold">{{ $row->absent_days }}</td>
                                @endif
                                @if(!empty($selectedColumns['leave_days']))
                                    <td class="text-center text-primary">{{ $row->leave_days }}</td>
                                @endif
                                @if(!empty($selectedColumns['rest_days']))
                                    <td class="text-center text-muted">{{ $row->rest_days }}</td>
                                @endif
                                @if(!empty($selectedColumns['late_minutes']))
                                    <td class="text-center">
                                        @if($row->late_minutes > 0)
                                            <span class="badge bg-label-warning fw-bold">{{ $formatMinutes($row->late_minutes) }}</span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['early_leave']))
                                    <td class="text-center">
                                        @if($row->early_leave_minutes > 0)
                                            <span class="badge bg-label-danger fw-bold">{{ $formatMinutes($row->early_leave_minutes) }}</span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['overtime']))
                                    <td class="text-center">
                                        @if($row->overtime_minutes > 0)
                                            <span class="badge bg-label-info fw-bold">{{ $formatMinutes($row->overtime_minutes, '+') }}</span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['total_working_hours']))
                                    <td class="text-center fw-bold text-dark">{{ $row->total_working_hours }} <small class="text-muted">س</small></td>
                                @endif
                                @if(!empty($selectedColumns['attendance_rate']))
                                    <td class="text-center">
                                        <span class="badge {{ $row->attendance_rate >= 90 ? 'bg-label-success' : ($row->attendance_rate >= 75 ? 'bg-label-warning' : 'bg-label-danger') }} fw-bold">
                                            {{ $row->attendance_rate }}%
                                        </span>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="20" class="text-center py-5">
                                    <div class="d-flex flex-column align-items-center justify-content-center">
                                        <div class="avatar avatar-xl bg-label-secondary rounded-circle mb-3 p-3">
                                            <i class="bx bx-calendar-x bx-lg"></i>
                                        </div>
                                        <h6 class="fw-bold mb-1 text-dark">{{ __('No attendance records match the filter criteria') }}</h6>
                                        <p class="text-muted small mb-0">{{ __('Please change the date range or filter criteria and try again.') }}</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    @else
                        {{-- Standard Attendance / Lateness / Absenteeism Rows --}}
                        @forelse($attendances as $index => $row)
                            <tr>
                                @if(!empty($selectedColumns['index']))
                                    <td class="text-center text-muted small">{{ $attendances->firstItem() + $index }}</td>
                                @endif

                                @if(!empty($selectedColumns['code']))
                                    <td>
                                        <span class="badge bg-label-dark font-monospace">{{ $row->employee->employee_code ?? '-' }}</span>
                                    </td>
                                @endif

                                @if(!empty($selectedColumns['employee']))
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="avatar avatar-xs">
                                                <span class="avatar-initial rounded-circle bg-label-primary font-weight-bold">
                                                    {{ mb_substr($row->employee->name ?? 'U', 0, 1) }}
                                                </span>
                                            </div>
                                            <span class="fw-bold text-dark">{{ $row->employee->name ?? '-' }}</span>
                                        </div>
                                    </td>
                                @endif

                                @if(!empty($selectedColumns['department']))
                                    <td>{{ $row->employee->department->name ?? '-' }}</td>
                                @endif

                                @if(!empty($selectedColumns['branch']))
                                    <td>{{ $row->employee->primaryBranch->name ?? '-' }}</td>
                                @endif

                                @if(!empty($selectedColumns['date']))
                                    <td class="text-center font-monospace">{{ $row->date ? $row->date->format('Y-m-d') : '-' }}</td>
                                @endif

                                @if(!empty($selectedColumns['day']))
                                    <td class="text-center text-muted small">{{ $row->date ? $row->date->translatedFormat('l') : '-' }}</td>
                                @endif

                                @if(!empty($selectedColumns['shift']))
                                    <td>
                                        <span class="badge bg-label-secondary">{{ $row->shift->name ?? '-' }}</span>
                                    </td>
                                @endif

                                @if(!empty($selectedColumns['check_in']))
                                    <td class="text-center font-monospace">
                                        @if($row->check_in)
                                            <span class="text-dark fw-semibold">{{ \Carbon\Carbon::parse($row->check_in)->format('H:i') }}</span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                @endif

                                @if(!empty($selectedColumns['check_out']))
                                    <td class="text-center font-monospace">
                                        @if($row->check_out)
                                            <span class="text-dark fw-semibold">{{ \Carbon\Carbon::parse($row->check_out)->format('H:i') }}</span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                @endif

                                @if(!empty($selectedColumns['work_hours']))
                                    <td class="text-center">
                                        @php $workedMins = (int) round((float)($row->total_working_hours ?? 0) * 60); @endphp
                                        @if($workedMins > 0)
                                            <span class="fw-bold">{{ $formatMinutes($workedMins) }}</span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                @endif

                                @if(!empty($selectedColumns['late_minutes']))
                                    <td class="text-center">
                                        @if($row->late_minutes > 0)
                                            <span class="badge bg-label-warning fw-bold">{{ $formatMinutes($row->late_minutes) }}</span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                @endif

                                @if(!empty($selectedColumns['early_leave']))
                                    <td class="text-center">
                                        @if($row->early_leave_minutes > 0)
                                            <span class="badge bg-label-danger fw-bold">{{ $formatMinutes($row->early_leave_minutes) }}</span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                @endif

                                @if(!empty($selectedColumns['overtime']))
                                    <td class="text-center">
                                        @if($row->overtime_minutes > 0)
                                            <span class="badge bg-label-info fw-bold">{{ $formatMinutes($row->overtime_minutes, '+') }}</span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                @endif

                                @if(!empty($selectedColumns['status']))
                                    <td class="text-center">
                                        @if($reportType === 'absenteeism')
                                            <span class="badge bg-label-danger fw-bold">{{ __('Unexcused Absence') }}</span>
                                        @elseif($row->status)
                                            <span class="badge {{ $row->status->badgeClass() }}">
                                                {{ $row->status->label() }}
                                            </span>
                                        @else
                                            <span class="badge bg-label-secondary">-</span>
                                        @endif
                                    </td>
                                @endif

                                @if(!empty($selectedColumns['reason']))
                                    <td>
                                        <span class="text-danger small">{{ $row->adjustment_reason ?: __('Unjustified - Administrative Action Required') }}</span>
                                    </td>
                                @endif

                                @if(!empty($selectedColumns['source']))
                                    <td class="text-center">
                                        @if($row->is_manual_adjusted)
                                            <span class="badge bg-label-warning" title="{{ $row->adjustment_reason }}">{{ __('Manual Adjustment') }}</span>
                                        @else
                                            <span class="badge bg-label-secondary">{{ __('Biometric') }}</span>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="20" class="text-center py-5">
                                    <div class="d-flex flex-column align-items-center justify-content-center">
                                        <div class="avatar avatar-xl bg-label-secondary rounded-circle mb-3 p-3">
                                            <i class="bx bx-calendar-x bx-lg"></i>
                                        </div>
                                        <h6 class="fw-bold mb-1 text-dark">{{ __('No attendance records match the filter criteria') }}</h6>
                                        <p class="text-muted small mb-0">{{ __('Please change the date range or filter criteria and try again.') }}</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    @endif
                </tbody>
            </table>
        </div>

        @include('hr::reports._pagination', ['records' => $attendances])
    </div>
    @endif

@section('page-script')
<script>
    window.setDatePreset = function(type) {
        const startInput = document.getElementById('start_date');
        const endInput = document.getElementById('end_date');
        if (!startInput || !endInput) return;

        const today = new Date();

        const formatDate = (d) => {
            const year = d.getFullYear();
            const month = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return `${year}-${month}-${day}`;
        };

        let startVal = '';
        let endVal = '';

        if (type === 'today') {
            startVal = formatDate(today);
            endVal = formatDate(today);
        } else if (type === 'yesterday') {
            const yest = new Date();
            yest.setDate(yest.getDate() - 1);
            startVal = formatDate(yest);
            endVal = formatDate(yest);
        } else if (type === 'this_week') {
            const now = new Date();
            const day = now.getDay(); // 0: Sun, 1: Mon, ..., 6: Sat
            // Week starts on Saturday in Arabic/Middle East
            const daysFromSaturday = (day + 1) % 7;
            const startOfWeek = new Date(now);
            startOfWeek.setDate(now.getDate() - daysFromSaturday);
            startVal = formatDate(startOfWeek);
            endVal = formatDate(new Date());
        } else if (type === 'this_month') {
            const startOfMonth = new Date(today.getFullYear(), today.getMonth(), 1);
            startVal = formatDate(startOfMonth);
            endVal = formatDate(today);
        } else if (type === 'last_month') {
            const startOfLastMonth = new Date(today.getFullYear(), today.getMonth() - 1, 1);
            const endOfLastMonth = new Date(today.getFullYear(), today.getMonth(), 0);
            startVal = formatDate(startOfLastMonth);
            endVal = formatDate(endOfLastMonth);
        }

        startInput.value = startVal;
        endInput.value = endVal;

        // Trigger flatpickr updates if initialized
        if (startInput._flatpickr) {
            startInput._flatpickr.setDate(startVal, true);
        }
        if (endInput._flatpickr) {
            endInput._flatpickr.setDate(endVal, true);
        }

        // Auto submit the filter form immediately
        const filterForm = document.getElementById('attendanceFilterForm');
        if (filterForm) {
            filterForm.submit();
        }
    };
</script>
@endsection

@endsection
