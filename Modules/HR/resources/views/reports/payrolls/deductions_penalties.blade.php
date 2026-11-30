@extends('layouts/contentNavbarLayout')

@section('title', __('Deductions & Penalties Report'))

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">

    <!-- Page Header & Action Buttons -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-3">
        <div>
            <h4 class="report-page-title fw-bold py-1 mb-0">
                <span class="text-muted fw-light">{{ __('Human Resources') }} / {{ __('Reports') }} /</span>
                {{ __('Deductions & Penalties Report') }}
            </h4>
        </div>

        <div class="report-actions d-flex align-items-center gap-2">
            <!-- Export CSV / Excel Button -->
            @can('hr.reports.payrolls.export')
            <a href="{{ route('hr.reports.payrolls.export', array_merge(request()->all(), ['report_type' => 'deductions_penalties'])) }}" class="btn btn-label-success">
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
            @endcan

            <!-- Smart Split Print Button -->
            @can('hr.reports.payrolls.print')
            <div class="btn-group">
                <a href="{{ route('hr.reports.payrolls.print', array_merge(request()->all(), ['report_type' => 'deductions_penalties'])) }}" target="_blank" class="btn btn-primary">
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
                               href="{{ route('hr.reports.payrolls.print', array_merge(request()->all(), ['report_type' => 'deductions_penalties', 'template_id' => $tpl->id])) }}">
                                <span>
                                    <i class="bx bx-file me-2 text-primary"></i> {{ $tpl->display_name }}
                                    <small class="text-muted d-block ps-4">({{ $tpl->page_size }} - {{ ucfirst($tpl->orientation) }})</small>
                                </span>
                                @if($tpl->code === 'payslip_voucher' || $tpl->is_default)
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

    <!-- Simple Filter Card -->
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-header report-filter-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h6 class="m-0 fw-bold text-dark d-flex align-items-center gap-2 text-nowrap">
                <i class="bx bx-filter-alt text-primary"></i> {{ __('Filter Report') }}
            </h6>
        </div>

        <div class="card-body pt-3">
            <form id="deductionsFilterForm" method="GET" action="{{ route('hr.reports.payrolls.deductions-penalties') }}">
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
                    <!-- Month -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('Month') }}</label>
                        <select id="deductions_month" name="month" class="form-select select2">
                            @foreach($monthOptions as $mVal => $mLabel)
                                <option value="{{ $mVal }}" {{ $selectedMonth === $mVal ? 'selected' : '' }}>
                                    {{ $mLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Start Date -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('From Date') }}</label>
                        <div class="input-group input-group-merge">
                            <span class="input-group-text"><i class="bx bx-calendar"></i></span>
                            <input type="text" id="start_date" name="start_date" class="form-control js-flatpickr-date"
                                   value="{{ $resolvedDateRange['start_date'] ?? now()->startOfMonth()->format('Y-m-d') }}" placeholder="YYYY-MM-DD">
                        </div>
                    </div>

                    <!-- End Date -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('To Date') }}</label>
                        <div class="input-group input-group-merge">
                            <span class="input-group-text"><i class="bx bx-calendar"></i></span>
                            <input type="text" id="end_date" name="end_date" class="form-control js-flatpickr-date"
                                   value="{{ $resolvedDateRange['end_date'] ?? now()->endOfMonth()->format('Y-m-d') }}" placeholder="YYYY-MM-DD">
                        </div>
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

                    <!-- Action Buttons -->
                    <div class="col-12 d-flex justify-content-end gap-2 mt-2">
                        <a href="{{ route('hr.reports.payrolls.deductions-penalties') }}" class="btn btn-outline-secondary">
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

    <!-- Clean Data Table Card -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h6 class="m-0 fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bx bx-table text-primary"></i> {{ __('Employees Deductions & Penalties Statement') }}
                </h6>
                <span class="badge bg-label-primary font-monospace">
                    {{ $resolvedDateRange['start_date'] }} ← {{ $resolvedDateRange['end_date'] }}
                </span>
                <span class="badge bg-label-secondary rounded-pill">
                    {{ method_exists($records, 'total') ? $records->total() : $records->count() }} {{ __('Employees') }}
                </span>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-hover align-top mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 45px;">#</th>
                        <th style="width: 100px;">{{ __('Employee Code') }}</th>
                        <th style="min-width: 170px;">{{ __('Employee Name') }}</th>
                        <th style="min-width: 175px;">{{ __('Absence') }}</th>
                        <th style="min-width: 215px;">{{ __('Lateness') }}</th>
                        <th style="min-width: 205px;">{{ __('Missing Fingerprint') }}</th>
                        <th style="min-width: 195px;">{{ __('Early Leave') }}</th>
                        <th style="min-width: 195px;">{{ __('Loan Installments') }}</th>
                        <th style="min-width: 245px;">{{ __('Penalties') }}</th>
                        <th class="text-center" style="width: 110px;">{{ __('Total Penalties') }}</th>
                    </tr>
                </thead>
                <tbody class="table-border-bottom-0">
                    @forelse($records as $index => $row)
                        @php
                            $detailUrl = route('hr.reports.payrolls.deductions-penalties.show', [
                                'employeeId' => $row->employee_id,
                                'month'      => $resolvedDateRange['month'] ?? now()->format('Y-m'),
                                'start_date' => $resolvedDateRange['start_date'] ?? null,
                                'end_date'   => $resolvedDateRange['end_date'] ?? null,
                            ]);
                        @endphp
                        <tr style="cursor: pointer;" onclick="window.location.href='{{ $detailUrl }}'">
                            <td class="text-center text-muted small">
                                {{ method_exists($records, 'firstItem') ? ($records->firstItem() + $index) : ($index + 1) }}
                            </td>
                            <td>
                                <span class="badge bg-label-secondary font-monospace">{{ $row->employee_code }}</span>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark">{{ $row->employee_name }}</div>
                                @if($row->employee->jobTitle?->name || $row->employee->department?->name)
                                    <small class="text-muted d-block">
                                        {{ $row->employee->jobTitle->name ?? '' }}
                                        @if($row->employee->jobTitle?->name && $row->employee->department?->name) • @endif
                                        {{ $row->employee->department->name ?? '' }}
                                    </small>
                                @endif
                            </td>

                            {{-- Absence --}}
                            <td class="small">
                                @if($row->absence_count > 0)
                                    <div class="fw-bold text-danger mb-1">{{ $row->absence_count }} {{ __('Day(s)') }}</div>
                                    @foreach($row->absence_days as $abs)
                                        <div class="py-1 border-top text-dark">
                                            <span class="font-monospace">{{ $abs->date }}</span>
                                            <span class="text-muted">({{ $abs->day_name }})</span>
                                        </div>
                                    @endforeach
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>

                            {{-- Lateness --}}
                            <td class="small">
                                @if($row->late_count > 0)
                                    <div class="fw-bold text-warning mb-1">
                                        {{ $row->late_count }} {{ __('Time(s)') }} ({{ $row->total_late_minutes }} {{ __('Min') }})
                                    </div>
                                    @foreach($row->late_details as $lt)
                                        <div class="py-1 border-top text-dark">
                                            <span class="font-monospace">{{ $lt->date }}</span>
                                            <span class="text-muted">({{ $lt->day_name }})</span>
                                            — <span class="fw-semibold text-warning">{{ $lt->late_minutes }} {{ __('Min') }}</span>
                                            <span class="text-muted font-monospace">[{{ $lt->check_in }}]</span>
                                        </div>
                                    @endforeach
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>

                            {{-- Missing Fingerprint --}}
                            <td class="small">
                                @if($row->missing_punch_count > 0)
                                    <div class="fw-bold text-info mb-1">{{ $row->missing_punch_count }} {{ __('Time(s)') }}</div>
                                    @foreach($row->missing_punch_details as $mp)
                                        <div class="py-1 border-top text-dark">
                                            <span class="font-monospace">{{ $mp->date }}</span>
                                            <span class="text-muted">({{ $mp->day_name }})</span>
                                            — <span class="text-info">{{ $mp->missing_label }}</span>
                                        </div>
                                    @endforeach
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>

                            {{-- Early Leave --}}
                            <td class="small">
                                @if($row->early_leave_count > 0)
                                    <div class="fw-bold text-secondary mb-1">
                                        {{ $row->early_leave_count }} {{ __('Time(s)') }} ({{ $row->total_early_leave_minutes }} {{ __('Min') }})
                                    </div>
                                    @foreach($row->early_leave_details as $el)
                                        <div class="py-1 border-top text-dark">
                                            <span class="font-monospace">{{ $el->date }}</span>
                                            <span class="text-muted">({{ $el->day_name }})</span>
                                            — <span class="fw-semibold text-danger">{{ $el->early_leave_minutes }} {{ __('Min') }}</span>
                                            <span class="text-muted font-monospace">[{{ $el->check_out }}]</span>
                                        </div>
                                    @endforeach
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>

                            {{-- Loan Installments --}}
                            <td class="small">
                                @if($row->loan_installments_count > 0)
                                    <div class="fw-bold text-primary mb-1">
                                        {{ $row->loan_installments_count }} {{ __('Installment(s)') }}
                                        <span class="text-danger font-monospace">(-{{ number_format($row->loan_installments_total_amount, 2) }})</span>
                                    </div>
                                    @foreach($row->loan_installments_details as $inst)
                                        <div class="py-1 border-top text-dark">
                                            <span class="font-monospace">{{ $inst->due_date }}</span>
                                            <span class="text-muted">({{ $inst->day_name }})</span>
                                            — <span class="text-danger fw-bold font-monospace">-{{ number_format($inst->amount, 2) }}</span>
                                        </div>
                                    @endforeach
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>

                            {{-- Penalties --}}
                            <td class="small">
                                @if($row->penalties_count > 0)
                                    <div class="fw-bold text-dark mb-1">{{ $row->penalties_count }} {{ __('Penalty(ies)') }}</div>
                                    @foreach($row->penalties_details as $pen)
                                        <div class="py-1 border-top">
                                            <div>
                                                <span class="font-monospace text-dark">{{ $pen->date }}</span>
                                                <span class="text-muted">({{ $pen->day_name }})</span>
                                                — <span class="fw-semibold text-primary">{{ $pen->type_name }}</span>
                                                <span class="text-danger fw-bold font-monospace">(-{{ number_format($pen->amount, 2) }})</span>
                                            </div>
                                            <div class="text-muted" style="font-size: 0.75rem;">
                                                {{ $pen->calculation_summary }} • {{ $pen->reason }}
                                            </div>
                                        </div>
                                    @endforeach
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>

                            {{-- Total Penalties --}}
                            <td class="text-center font-monospace fw-bold {{ $row->penalties_total_amount > 0 ? 'text-danger' : 'text-muted' }}">
                                {{ $row->penalties_total_amount > 0 ? '-' . number_format($row->penalties_total_amount, 2) : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-5">
                                <div class="d-flex flex-column align-items-center justify-content-center">
                                    <div class="avatar avatar-xl bg-label-secondary rounded-circle mb-3 p-3">
                                        <i class="bx bx-calendar-exclamation bx-lg"></i>
                                    </div>
                                    <h6 class="fw-bold mb-1 text-dark">{{ __('No deductions or penalties records match the filter criteria') }}</h6>
                                    <p class="text-muted small mb-0">{{ __('Please change the month or date range and try again.') }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('hr::reports._pagination', ['records' => $records])
    </div>
</div>

@section('page-script')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const monthInput = document.getElementById('deductions_month');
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
