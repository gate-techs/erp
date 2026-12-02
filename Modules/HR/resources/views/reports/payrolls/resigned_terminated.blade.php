@extends('layouts/contentNavbarLayout')

@section('title', __('Resigned & Terminated Employees Report'))

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">

    <!-- Page Header & Actions -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-3">
        <div>
            <h4 class="report-page-title fw-bold py-1 mb-0">
                <span class="text-muted fw-light">{{ __('Human Resources') }} / {{ __('Reports') }} /</span>
                {{ __('Resigned & Terminated Employees Report') }}
            </h4>
        </div>

        <div class="report-actions d-flex align-items-center gap-2">
            @can('hr.reports.payrolls.export')
            <a href="{{ route('hr.reports.payrolls.resigned-terminated.export', request()->all()) }}" class="btn btn-label-success">
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
            @endcan

            @can('hr.reports.payrolls.print')
            <div class="btn-group">
                <a href="{{ route('hr.reports.payrolls.resigned-terminated.print', request()->all()) }}" target="_blank" class="btn btn-primary">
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
                               href="{{ route('hr.reports.payrolls.resigned-terminated.print', array_merge(request()->all(), ['template_id' => $tpl->id])) }}">
                                <span>
                                    <i class="bx bx-file me-2 text-primary"></i> {{ $tpl->display_name }}
                                    <small class="text-muted d-block ps-4">({{ $tpl->page_size }} - {{ ucfirst($tpl->orientation) }})</small>
                                </span>
                                @if($tpl->is_default)
                                    <span class="badge bg-label-primary small">{{ __('Recommended') }}</span>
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

    <!-- KPI Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-3 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small d-block mb-1">{{ __('Total Exits') }}</span>
                        <h3 class="fw-bold mb-0 text-dark">{{ $kpis['total_exits'] ?? 0 }}</h3>
                    </div>
                    <div class="avatar avatar-md bg-label-primary rounded p-2 d-flex align-items-center justify-content-center">
                        <i class="bx bx-user-minus fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-3 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small d-block mb-1">{{ __('Resigned') }}</span>
                        <h3 class="fw-bold mb-0 text-warning">{{ $kpis['resigned_count'] ?? 0 }}</h3>
                    </div>
                    <div class="avatar avatar-md bg-label-warning rounded p-2 d-flex align-items-center justify-content-center">
                        <i class="bx bx-log-out fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-3 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small d-block mb-1">{{ __('Terminated') }}</span>
                        <h3 class="fw-bold mb-0 text-danger">{{ $kpis['terminated_count'] ?? 0 }}</h3>
                    </div>
                    <div class="avatar avatar-md bg-label-danger rounded p-2 d-flex align-items-center justify-content-center">
                        <i class="bx bx-user-x fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-3 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small d-block mb-1">{{ __('Total Net Settlement') }}</span>
                        <h3 class="fw-bold mb-0 text-info font-monospace">{{ number_format($kpis['total_net_settlement'] ?? 0, 2) }}</h3>
                    </div>
                    <div class="avatar avatar-md bg-label-info rounded p-2 d-flex align-items-center justify-content-center">
                        <i class="bx bx-wallet fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Card -->
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-header bg-transparent border-bottom py-3">
            <h6 class="m-0 fw-bold text-dark d-flex align-items-center gap-2">
                <i class="bx bx-filter-alt text-primary"></i> {{ __('Filter Report') }}
            </h6>
        </div>
        <div class="card-body pt-3">
            <form id="resignedFilterForm" method="GET" action="{{ route('hr.reports.payrolls.resigned-terminated') }}">
                @php
                    $selectedMonth = $resolvedDateRange['month'] ?? now()->format('Y-m');
                    $monthOptions = collect();
                    for ($i = 0; $i < 24; $i++) {
                        $mCarbon = now()->startOfMonth()->subMonths($i);
                        $mVal = $mCarbon->format('Y-m');
                        $monthOptions->put($mVal, $mCarbon->translatedFormat('F Y') . " ({$mVal})");
                    }
                    if ($selectedMonth && !$monthOptions->has($selectedMonth) && preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
                        $mCarbon = \Carbon\Carbon::createFromFormat('Y-m', $selectedMonth);
                        $monthOptions->prepend($mCarbon->translatedFormat('F Y') . " ({$selectedMonth})", $selectedMonth);
                    }
                @endphp

                <div class="row g-3 align-items-end">
                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('Month') }}</label>
                        <select id="exit_month" name="month" class="form-select select2">
                            @foreach($monthOptions as $mVal => $mLabel)
                                <option value="{{ $mVal }}" {{ $selectedMonth === $mVal ? 'selected' : '' }}>{{ $mLabel }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('From Date') }}</label>
                        <input type="text" id="start_date" name="start_date" class="form-control js-flatpickr-date"
                               value="{{ $resolvedDateRange['start_date'] }}" placeholder="YYYY-MM-DD">
                    </div>

                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('To Date') }}</label>
                        <input type="text" id="end_date" name="end_date" class="form-control js-flatpickr-date"
                               value="{{ $resolvedDateRange['end_date'] }}" placeholder="YYYY-MM-DD">
                    </div>

                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('Status') }}</label>
                        <select name="status" class="form-select select2">
                            <option value="all" {{ request('status', 'all') === 'all' ? 'selected' : '' }}>{{ __('All') }}</option>
                            <option value="resigned" {{ request('status') === 'resigned' ? 'selected' : '' }}>{{ __('Resigned') }}</option>
                            <option value="terminated" {{ request('status') === 'terminated' ? 'selected' : '' }}>{{ __('Terminated') }}</option>
                        </select>
                    </div>

                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('Department') }}</label>
                        <select name="department_id" class="form-select select2">
                            <option value="">{{ __('All Departments') }}</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" {{ request('department_id') == $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('Branch') }}</label>
                        <select name="branch_id" class="form-select select2">
                            <option value="">{{ __('All Branches') }}</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}" {{ request('branch_id') == $branch->id ? 'selected' : '' }}>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12 d-flex justify-content-end gap-2 mt-2">
                        <a href="{{ route('hr.reports.payrolls.resigned-terminated') }}" class="btn btn-outline-secondary">
                            <i class="bx bx-reset me-1"></i> {{ __('Reset') }}
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="bx bx-filter-alt me-1"></i> {{ __('Filter Results') }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Data Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h6 class="m-0 fw-bold text-dark">
                    <i class="bx bx-table text-primary me-1"></i> {{ __('Resigned & Terminated Employees Statement') }}
                </h6>
                <span class="badge bg-label-primary font-monospace">
                    {{ $resolvedDateRange['start_date'] }} ← {{ $resolvedDateRange['end_date'] }}
                </span>
                <span class="badge bg-label-secondary rounded-pill">{{ $records->count() }} {{ __('Employees') }}</span>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 45px;">#</th>
                        <th>{{ __('Employee Code') }}</th>
                        <th>{{ __('Employee Name') }}</th>
                        <th>{{ __('Department') }}</th>
                        <th>{{ __('Branch') }}</th>
                        <th class="text-center">{{ __('Status') }}</th>
                        <th class="text-center">{{ __('Hire Date') }}</th>
                        <th class="text-center">{{ __('Last Working Day') }}</th>
                        <th>{{ __('Leaving Reason') }}</th>
                        <th class="text-center">{{ __('Clearance Status') }}</th>
                        <th class="text-center">{{ __('Net Settlement') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($records as $index => $row)
                        <tr>
                            <td class="text-center text-muted small">{{ $index + 1 }}</td>
                            <td><span class="badge bg-label-secondary font-monospace">{{ $row->employee_code }}</span></td>
                            <td>
                                <div class="fw-semibold text-dark">{{ $row->employee_name }}</div>
                                <small class="text-muted">{{ $row->job_title }}</small>
                            </td>
                            <td>{{ $row->department_name }}</td>
                            <td>{{ $row->branch_name }}</td>
                            <td class="text-center">
                                <span class="badge {{ $row->status_badge }}">{{ $row->status_label }}</span>
                            </td>
                            <td class="text-center font-monospace">{{ $row->hire_date }}</td>
                            <td class="text-center font-monospace fw-bold text-danger">{{ $row->exit_date }}</td>
                            <td>
                                <span class="fw-semibold text-dark">{{ $row->leaving_reason_label }}</span>
                                @if($row->reason_details !== '-')
                                    <small class="d-block text-muted">{{ $row->reason_details }}</small>
                                @endif
                            </td>
                            <td class="text-center">
                                @if($row->clearance_id)
                                    <a href="{{ route('hr.exit-clearances.show', $row->clearance_id) }}" class="badge {{ $row->clearance_status_badge }}">
                                        {{ $row->clearance_code }} — {{ $row->clearance_status_label }}
                                    </a>
                                @else
                                    <span class="badge {{ $row->clearance_status_badge }}">{{ $row->clearance_status_label }}</span>
                                @endif
                            </td>
                            <td class="text-center font-monospace fw-bold text-primary">{{ number_format($row->net_settlement, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="text-center py-5">
                                <div class="d-flex flex-column align-items-center justify-content-center">
                                    <div class="avatar avatar-xl bg-label-secondary rounded-circle mb-3 p-3">
                                        <i class="bx bx-user-x bx-lg"></i>
                                    </div>
                                    <h6 class="fw-bold mb-1 text-dark">{{ __('No resigned or terminated employees found') }}</h6>
                                    <p class="text-muted small mb-0">{{ __('Please change the month or date range and try again.') }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

@section('page-script')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const monthInput = document.getElementById('exit_month');
        const startInput = document.getElementById('start_date');
        const endInput = document.getElementById('end_date');

        const syncMonthToDates = function(val) {
            if (!val || !/^\d{4}-\d{2}$/.test(val)) return;
            const [y, m] = val.split('-').map(Number);
            const firstDay = `${y}-${String(m).padStart(2, '0')}-01`;
            const lastDateObj = new Date(y, m, 0);
            const lastDay = `${y}-${String(m).padStart(2, '0')}-${String(lastDateObj.getDate()).padStart(2, '0')}`;

            startInput.value = firstDay;
            endInput.value = lastDay;
            if (startInput._flatpickr) startInput._flatpickr.setDate(firstDay, true);
            if (endInput._flatpickr) endInput._flatpickr.setDate(lastDay, true);
        };

        if (monthInput && startInput && endInput) {
            monthInput.addEventListener('change', function() {
                syncMonthToDates(this.value);
            });
            if (window.jQuery) {
                jQuery(monthInput).on('select2:select', function(e) {
                    syncMonthToDates(e.params?.data?.id || this.value);
                });
            }
        }
    });
</script>
@endsection
@endsection
