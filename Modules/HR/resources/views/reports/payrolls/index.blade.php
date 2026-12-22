@extends('layouts/contentNavbarLayout')

@section('title', __('تقارير الرواتب والمالية'))

@section('content')

    <!-- Page Header & Action Buttons -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-3">
        <div>
            <h4 class="report-page-title fw-bold py-1 mb-0">
                <span class="text-muted fw-light">{{ __('الموارد البشرية') }} / {{ __('التقارير') }} /</span> 
                @if($reportType === 'loans')
                    {{ __('تقرير السلف والأقساط') }}
                @elseif($reportType === 'rewards_penalties')
                    {{ __('تقرير المكافآت والجزاءات') }}
                @elseif($reportType === 'deductions_penalties')
                    {{ __('تقرير الخصومات والجزاءات التفصيلي') }}
                @elseif($reportType === 'eos')
                    {{ __('تقرير مخصصات نهاية الخدمة (EOS)') }}
                @else
                    {{ __('مسير الرواتب الشهري المجمع') }}
                @endif
            </h4>
        </div>

        <div class="report-actions d-flex align-items-center gap-2">
            <!-- Column Selector Dropdown -->
            <div class="dropdown">
                <button class="btn btn-outline-secondary dropdown-toggle" type="button" id="columnSelectorDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                    <i class="bx bx-columns me-1"></i> {{ __('تخصيص الأعمدة') }}
                </button>
                <div class="dropdown-menu dropdown-menu-end p-3 shadow-lg" style="min-width: 280px; max-height: 400px; overflow-y: auto;" aria-labelledby="columnSelectorDropdown">
                    <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                        <span class="fw-bold text-dark small">{{ __('الأعمدة الظاهرة في الجدول والطباعة') }}</span>
                    </div>
                    <form id="columnsForm" method="GET" action="{{ route('hr.reports.payrolls.index') }}">
                        <input type="hidden" name="report_type" value="{{ $reportType }}">
                        <!-- Preserve current filter inputs -->
                        @foreach(request()->except(['columns', 'page', 'report_type']) as $k => $v)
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
                                @if($colKey !== 'actions')
                                    <div class="form-check form-switch mb-1">
                                        <input class="form-check-input col-toggle-checkbox" type="checkbox" name="columns[]" value="{{ $colKey }}" id="col_{{ $colKey }}" {{ !empty($selectedColumns[$colKey]) ? 'checked' : '' }}>
                                        <label class="form-check-label small" for="col_{{ $colKey }}">
                                            {{ $colDef['label'] }}
                                        </label>
                                    </div>
                                @endif
                            @endforeach
                        </div>

                        <div class="d-grid gap-2 mt-3 pt-2 border-top">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="bx bx-check me-1"></i> {{ __('تطبيق الأعمدة') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Export CSV / Excel Button -->
            @can('hr.reports.payrolls.export')
            <a href="{{ route('hr.reports.payrolls.export', array_merge(request()->all(), ['report_type' => $reportType])) }}" class="btn btn-label-success">
                <i class="bx bx-export me-1"></i> {{ __('تصدير Excel') }}
            </a>
            @endcan

            <!-- Smart Split Print Button -->
            @can('hr.reports.payrolls.print')
            <div class="btn-group">
                <a href="{{ route('hr.reports.payrolls.print', array_merge(request()->all(), ['report_type' => $reportType])) }}" target="_blank" class="btn btn-primary">
                    <i class="bx bx-printer me-1"></i> {{ __('طباعة الكشف') }}
                </a>
                <button type="button" class="btn btn-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="visually-hidden">{{ __('خيارات القوالب') }}</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow">
                    <li><h6 class="dropdown-header text-uppercase small">{{ __('اختر قالب الطباعة:') }}</h6></li>
                    @forelse($printTemplates as $tpl)
                        <li>
                            <a class="dropdown-item d-flex align-items-center justify-content-between py-2" target="_blank" 
                               href="{{ route('hr.reports.payrolls.print', array_merge(request()->all(), ['report_type' => $reportType, 'template_id' => $tpl->id])) }}">
                                <span>
                                    <i class="bx bx-file me-2 text-primary"></i> {{ $tpl->display_name }}
                                    <small class="text-muted d-block ps-4">({{ $tpl->page_size }} - {{ ucfirst($tpl->orientation) }})</small>
                                </span>
                                @if($tpl->code === 'payslip_voucher' || $tpl->is_default)
                                    <span class="badge bg-label-primary small">{{ __('موصى به') }}</span>
                                @endif
                            </a>
                        </li>
                    @empty
                        <li><span class="dropdown-item text-muted">{{ __('لا توجد قوالب نشطة') }}</span></li>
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
                <a class="nav-link {{ $reportType === 'payroll_sheet' ? 'active' : '' }}" 
                   href="{{ route('hr.reports.payrolls.index', array_merge(request()->except(['page', 'columns']), ['report_type' => 'payroll_sheet'])) }}">
                    <i class="bx bx-spreadsheet me-1"></i> {{ __('مسير الرواتب الشهري المجمع') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $reportType === 'loans' ? 'active' : '' }}" 
                   href="{{ route('hr.reports.payrolls.index', array_merge(request()->except(['page', 'columns']), ['report_type' => 'loans'])) }}">
                    <i class="bx bx-credit-card me-1"></i> {{ __('تقرير السلف والأقساط') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $reportType === 'rewards_penalties' ? 'active' : '' }}" 
                   href="{{ route('hr.reports.payrolls.index', array_merge(request()->except(['page', 'columns']), ['report_type' => 'rewards_penalties'])) }}">
                    <i class="bx bx-badge-check me-1"></i> {{ __('تقرير المكافآت والجزاءات') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $reportType === 'eos' ? 'active' : '' }}" 
                   href="{{ route('hr.reports.payrolls.index', array_merge(request()->except(['page', 'columns']), ['report_type' => 'eos'])) }}">
                    <i class="bx bx-shield-quarter me-1"></i> {{ __('مخصصات نهاية الخدمة (EOS)') }}
                </a>
            </li>
        </ul>
    </div>

    @if($reportType === 'deductions_penalties')
        <!-- KPI Summary Cards for Deductions & Penalties -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body p-3 d-flex align-items-center justify-content-between">
                        <div>
                            <span class="text-muted small d-block mb-1">{{ __('إجمالي أيام الغياب') }}</span>
                            <h3 class="fw-bold mb-0 text-danger">{{ $kpis['total_absence_days'] ?? 0 }} <small class="fs-6 fw-normal text-muted">{{ __('يوم') }}</small></h3>
                            <small class="text-muted">{{ $kpis['employees_with_absence'] ?? 0 }} {{ __('موظف') }}</small>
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
                            <span class="text-muted small d-block mb-1">{{ __('إجمالي التأخيرات') }}</span>
                            <h3 class="fw-bold mb-0 text-warning">{{ $kpis['total_late_count'] ?? 0 }} <small class="fs-6 fw-normal text-muted">{{ __('مرة') }}</small></h3>
                            <small class="text-muted">{{ $kpis['total_late_minutes'] ?? 0 }} {{ __('دقيقة') }} ({{ $kpis['employees_with_late'] ?? 0 }} {{ __('موظف') }})</small>
                        </div>
                        <div class="avatar avatar-md bg-label-warning rounded p-2 d-flex align-items-center justify-content-center">
                            <i class="bx bx-time-five fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body p-3 d-flex align-items-center justify-content-between">
                        <div>
                            <span class="text-muted small d-block mb-1">{{ __('حالات عدم البصمة') }}</span>
                            <h3 class="fw-bold mb-0 text-info">{{ $kpis['total_missing_punches'] ?? 0 }} <small class="fs-6 fw-normal text-muted">{{ __('حالة') }}</small></h3>
                            <small class="text-muted">{{ __('دخول:') }} {{ $kpis['total_missing_in'] ?? 0 }} • {{ __('خروج:') }} {{ $kpis['total_missing_out'] ?? 0 }}</small>
                        </div>
                        <div class="avatar avatar-md bg-label-info rounded p-2 d-flex align-items-center justify-content-center">
                            <i class="bx bx-fingerprint fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body p-3 d-flex align-items-center justify-content-between">
                        <div>
                            <span class="text-muted small d-block mb-1">{{ __('إجمالي الجزاءات المالية') }}</span>
                            <h3 class="fw-bold mb-0 text-dark">{{ number_format($kpis['total_penalties_amount'] ?? 0, 2) }}</h3>
                            <small class="text-muted">{{ $kpis['total_penalties_count'] ?? 0 }} {{ __('جزاء مسجل') }}</small>
                        </div>
                        <div class="avatar avatar-md bg-label-primary rounded p-2 d-flex align-items-center justify-content-center">
                            <i class="bx bx-error-circle fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Advanced Filter Card -->
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-header report-filter-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h6 class="m-0 fw-bold text-dark d-flex align-items-center gap-2 text-nowrap">
                <i class="bx bx-filter-alt text-primary"></i> {{ __('معايير التصفية والبحث') }}
            </h6>

            @if($reportType === 'rewards_penalties' || $reportType === 'loans' || $reportType === 'deductions_penalties')
                <!-- Quick Date Presets -->
                @php
                    $todayDate = now()->format('Y-m-d');
                    $yesterdayDate = now()->subDay()->format('Y-m-d');
                    $startOfWeek = now()->startOfWeek(\Carbon\Carbon::SATURDAY)->format('Y-m-d');
                    $startOfMonth = now()->startOfMonth()->format('Y-m-d');
                    $startOfLastMonth = now()->subMonth()->startOfMonth()->format('Y-m-d');
                    $endOfLastMonth = now()->subMonth()->endOfMonth()->format('Y-m-d');

                    $curStart = $reportType === 'deductions_penalties'
                        ? ($resolvedDateRange['start_date'] ?? $startOfMonth)
                        : request('start_date', $startOfMonth);
                    $curEnd = $reportType === 'deductions_penalties'
                        ? ($resolvedDateRange['end_date'] ?? $todayDate)
                        : request('end_date', $todayDate);

                    $isToday = ($curStart === $todayDate && $curEnd === $todayDate);
                    $isYesterday = ($curStart === $yesterdayDate && $curEnd === $yesterdayDate);
                    $isThisWeek = ($curStart === $startOfWeek && $curEnd === $todayDate);
                    $isThisMonth = ($curStart === $startOfMonth && $curEnd === $todayDate);
                    $isLastMonth = ($curStart === $startOfLastMonth && $curEnd === $endOfLastMonth);
                @endphp
                <div class="btn-group btn-group-sm date-presets" role="group">
                    <button type="button" class="btn btn-outline-primary {{ $isToday ? 'active' : '' }}" onclick="setDatePreset('today')">{{ __('اليوم') }}</button>
                    <button type="button" class="btn btn-outline-primary {{ $isYesterday ? 'active' : '' }}" onclick="setDatePreset('yesterday')">{{ __('أمس') }}</button>
                    <button type="button" class="btn btn-outline-primary {{ $isThisWeek ? 'active' : '' }}" onclick="setDatePreset('this_week')">{{ __('هذا الأسبوع') }}</button>
                    <button type="button" class="btn btn-outline-primary {{ $isThisMonth ? 'active' : '' }}" onclick="setDatePreset('this_month')">{{ __('هذا الشهر') }}</button>
                    <button type="button" class="btn btn-outline-primary {{ $isLastMonth ? 'active' : '' }}" onclick="setDatePreset('last_month')">{{ __('الشهر السابق') }}</button>
                </div>
            @endif
        </div>

        <div class="card-body pt-3">
            <form id="payrollFilterForm" method="GET" action="{{ route('hr.reports.payrolls.index') }}">
                <input type="hidden" name="report_type" value="{{ $reportType }}">
                
                <!-- Preserve currently selected columns in the filter form -->
                @foreach($availableColumns as $colKey => $colDef)
                    @if(!empty($selectedColumns[$colKey]))
                        <input type="hidden" name="columns[]" value="{{ $colKey }}">
                    @endif
                @endforeach

                <div class="row g-3">
                    @if($reportType === 'payroll_sheet')
                        <!-- Payroll Month -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('شهر المسير') }}</label>
                            <select name="payroll_month" class="form-select select2">
                                <option value="">{{ __('جميع الأشهر') }}</option>
                                @php
                                    $uniqueMonths = $payrolls->pluck('payroll_month')->unique()->filter()->values();
                                @endphp
                                @foreach($uniqueMonths as $m)
                                    <option value="{{ $m }}" {{ request('payroll_month') == $m ? 'selected' : '' }}>
                                        {{ $m }} ({{ \Carbon\Carbon::parse($m . '-01')->translatedFormat('F Y') }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Specific Payroll Run -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('مسير محدد') }}</label>
                            <select name="payroll_id" class="form-select select2">
                                <option value="">{{ __('جميع المسيرات') }}</option>
                                @foreach($payrolls as $p)
                                    <option value="{{ $p->id }}" {{ request('payroll_id') == $p->id ? 'selected' : '' }}>
                                        {{ $p->payroll_number }} - {{ $p->payroll_month }} ({{ $p->title ?: __('مسير عام') }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Payment Status -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('حالة الصرف') }}</label>
                            <select name="payment_status" class="form-select select2">
                                <option value="">{{ __('جميع الحالات') }}</option>
                                @foreach($paymentStatuses as $pst)
                                    <option value="{{ $pst->value }}" {{ request('payment_status') == $pst->value ? 'selected' : '' }}>
                                        {{ $pst->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                    @elseif($reportType === 'loans')
                        <!-- Loan Status -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('حالة السلفة') }}</label>
                            <select name="status" class="form-select select2">
                                <option value="">{{ __('جميع الحالات') }}</option>
                                @foreach($loanStatuses as $ls)
                                    <option value="{{ $ls->value }}" {{ request('status') == $ls->value ? 'selected' : '' }}>
                                        {{ $ls->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Loan Type -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('نوع السلفة') }}</label>
                            <select name="loan_type" class="form-select select2">
                                <option value="">{{ __('جميع الأنواع') }}</option>
                                @foreach($loanTypes as $lt)
                                    <option value="{{ $lt->value }}" {{ request('loan_type') == $lt->value ? 'selected' : '' }}>
                                        {{ $lt->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Start Date -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('من تاريخ') }}</label>
                            <div class="input-group input-group-merge">
                                <span class="input-group-text"><i class="bx bx-calendar"></i></span>
                                <input type="text" id="start_date" name="start_date" class="form-control js-flatpickr-date" 
                                       value="{{ request('start_date') }}" placeholder="YYYY-MM-DD">
                            </div>
                        </div>

                        <!-- End Date -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('إلى تاريخ') }}</label>
                            <div class="input-group input-group-merge">
                                <span class="input-group-text"><i class="bx bx-calendar"></i></span>
                                <input type="text" id="end_date" name="end_date" class="form-control js-flatpickr-date" 
                                       value="{{ request('end_date') }}" placeholder="YYYY-MM-DD">
                            </div>
                        </div>

                    @elseif($reportType === 'rewards_penalties')
                        <!-- Item Kind -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('النوع') }}</label>
                            <select name="item_type" class="form-select select2">
                                <option value="all" {{ request('item_type', 'all') === 'all' ? 'selected' : '' }}>{{ __('الكل (مكافآت وجزاءات)') }}</option>
                                <option value="reward" {{ request('item_type') === 'reward' ? 'selected' : '' }}>{{ __('مكافآت وحوافز فقط') }}</option>
                                <option value="penalty" {{ request('item_type') === 'penalty' ? 'selected' : '' }}>{{ __('جزاءات واستقطاعات فقط') }}</option>
                            </select>
                        </div>

                        <!-- Start Date -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('من تاريخ') }}</label>
                            <div class="input-group input-group-merge">
                                <span class="input-group-text"><i class="bx bx-calendar"></i></span>
                                <input type="text" id="start_date" name="start_date" class="form-control js-flatpickr-date" 
                                       value="{{ request('start_date', now()->startOfMonth()->format('Y-m-d')) }}" placeholder="YYYY-MM-DD">
                            </div>
                        </div>

                        <!-- End Date -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('إلى تاريخ') }}</label>
                            <div class="input-group input-group-merge">
                                <span class="input-group-text"><i class="bx bx-calendar"></i></span>
                                <input type="text" id="end_date" name="end_date" class="form-control js-flatpickr-date" 
                                       value="{{ request('end_date', now()->format('Y-m-d')) }}" placeholder="YYYY-MM-DD">
                            </div>
                        </div>

                    @elseif($reportType === 'deductions_penalties')
                        <!-- Month Filter -->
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
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('الشهر') }}</label>
                            <select id="deductions_month" name="month" class="form-select select2">
                                @foreach($monthOptions as $mVal => $mLabel)
                                    <option value="{{ $mVal }}" {{ $selectedMonth === $mVal ? 'selected' : '' }}>
                                        {{ $mLabel }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Start Date (Filter by Days) -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('من تاريخ (فلترة بالأيام)') }}</label>
                            <div class="input-group input-group-merge">
                                <span class="input-group-text"><i class="bx bx-calendar"></i></span>
                                <input type="text" id="start_date" name="start_date" class="form-control js-flatpickr-date"
                                       value="{{ $resolvedDateRange['start_date'] ?? now()->startOfMonth()->format('Y-m-d') }}" placeholder="YYYY-MM-DD">
                            </div>
                        </div>

                        <!-- End Date (Filter by Days) -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('إلى تاريخ (فلترة بالأيام)') }}</label>
                            <div class="input-group input-group-merge">
                                <span class="input-group-text"><i class="bx bx-calendar"></i></span>
                                <input type="text" id="end_date" name="end_date" class="form-control js-flatpickr-date"
                                       value="{{ $resolvedDateRange['end_date'] ?? now()->endOfMonth()->format('Y-m-d') }}" placeholder="YYYY-MM-DD">
                            </div>
                        </div>

                        <!-- Violation Type Filter -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('نطاق العرض / المخالفة') }}</label>
                            <select name="violation_filter" class="form-select select2">
                                <option value="has_any" {{ request('violation_filter', 'has_any') === 'has_any' ? 'selected' : '' }}>{{ __('من لديهم خصومات أو جزاءات فقط') }}</option>
                                <option value="all" {{ request('violation_filter') === 'all' ? 'selected' : '' }}>{{ __('جميع الموظفين (شامل الملتزمين)') }}</option>
                                <option value="has_absence" {{ request('violation_filter') === 'has_absence' ? 'selected' : '' }}>{{ __('لديهم غياب فقط') }}</option>
                                <option value="has_late" {{ request('violation_filter') === 'has_late' ? 'selected' : '' }}>{{ __('لديهم تأخيرات فقط') }}</option>
                                <option value="has_missing_punch" {{ request('violation_filter') === 'has_missing_punch' ? 'selected' : '' }}>{{ __('لديهم عدم بصمة فقط') }}</option>
                                <option value="has_penalty" {{ request('violation_filter') === 'has_penalty' ? 'selected' : '' }}>{{ __('لديهم جزاءات فقط') }}</option>
                            </select>
                        </div>

                        <!-- Penalty Status Filter -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('حالة الجزاءات') }}</label>
                            <select name="penalty_status" class="form-select select2">
                                <option value="active" {{ request('penalty_status', 'active') === 'active' ? 'selected' : '' }}>{{ __('الفعّالة (باستثناء الملغاة)') }}</option>
                                <option value="all" {{ request('penalty_status') === 'all' ? 'selected' : '' }}>{{ __('جميع الحالات (شامل الملغاة)') }}</option>
                                @foreach($penaltyStatuses as $pst)
                                    <option value="{{ $pst->value }}" {{ request('penalty_status') === $pst->value ? 'selected' : '' }}>
                                        {{ $pst->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                    @elseif($reportType === 'eos')
                        <!-- As of Date -->
                        <div class="col-md-3 col-sm-6">
                            <label class="form-label small fw-semibold">{{ __('حتى تاريخ (As of Date)') }}</label>
                            <div class="input-group input-group-merge">
                                <span class="input-group-text"><i class="bx bx-calendar"></i></span>
                                <input type="text" id="as_of_date" name="as_of_date" class="form-control js-flatpickr-date" 
                                       value="{{ request('as_of_date', now()->format('Y-m-d')) }}" placeholder="YYYY-MM-DD">
                            </div>
                        </div>
                    @endif

                    <!-- Department -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('القسم / الإدارة') }}</label>
                        <select name="department_id" class="form-select select2">
                            <option value="">{{ __('جميع الأقسام') }}</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" {{ request('department_id') == $dept->id ? 'selected' : '' }}>
                                    {{ $dept->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Branch -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('الفرع') }}</label>
                        <select name="branch_id" class="form-select select2">
                            <option value="">{{ __('جميع الفروع') }}</option>
                            <option value="head_office" {{ request('branch_id') === 'head_office' ? 'selected' : '' }}>{{ __('Head Office') }}</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}" {{ request('branch_id') == $branch->id ? 'selected' : '' }}>
                                    {{ $branch->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Employee -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('الموظف') }}</label>
                        <select name="employee_id" class="form-select select2">
                            <option value="">{{ __('جميع الموظفين') }}</option>
                            @foreach($employees as $emp)
                                <option value="{{ $emp->id }}" {{ request('employee_id') == $emp->id ? 'selected' : '' }}>
                                    {{ $emp->employee_code }} - {{ $emp->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Per Page -->
                    <div class="col-md-3 col-sm-6">
                        <label class="form-label small fw-semibold">{{ __('عدد السجلات في الصفحة') }}</label>
                        <select name="per_page" class="form-select">
                            <option value="15" {{ request('per_page') == 15 ? 'selected' : '' }}>15</option>
                            <option value="25" {{ request('per_page', 25) == 25 ? 'selected' : '' }}>25</option>
                            <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>50</option>
                            <option value="100" {{ request('per_page') == 100 ? 'selected' : '' }}>100</option>
                        </select>
                    </div>

                    <!-- Action Buttons -->
                    <div class="col-12 report-filter-actions d-flex justify-content-end gap-2 mt-2">
                        <a href="{{ route('hr.reports.payrolls.index', ['report_type' => $reportType]) }}" class="btn btn-outline-secondary">
                            <i class="bx bx-reset me-1"></i> {{ __('إعادة تعيين') }}
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="bx bx-filter-alt me-1"></i> {{ __('تصفية النتائج') }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Data Table Card -->
    <div class="card border-0 shadow-sm">
        @if($reportType === 'deductions_penalties')
            <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h6 class="m-0 fw-bold text-dark d-flex align-items-center gap-2">
                        <i class="bx bx-table text-primary"></i> {{ __('بيان الخصومات والجزاءات التفصيلي للموظفين') }}
                    </h6>
                    <span class="badge bg-label-primary font-monospace">
                        {{ $resolvedDateRange['start_date'] }} ← {{ $resolvedDateRange['end_date'] }}
                    </span>
                    <span class="badge bg-label-secondary rounded-pill">
                        {{ method_exists($records, 'total') ? $records->total() : $records->count() }} {{ __('موظف') }}
                    </span>
                </div>
                @if($records->count() > 0)
                    <button type="button" id="toggleAllDetailsBtn" class="btn btn-sm btn-outline-primary" onclick="toggleAllDeductionDetails()">
                        <i class="bx bx-expand-vertical me-1"></i> <span>{{ __('توسيع جميع التفاصيل') }}</span>
                    </button>
                @endif
            </div>
        @endif
        @if($reportType === 'payroll_sheet')
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 border-bottom bg-light-subtle small">
                <span class="fw-semibold text-muted"><i class="bx bx-git-compare me-1"></i> {{ __('Changes Legend') }}:</span>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="badge bg-label-success">NEW</span> <span class="text-muted me-2">{{ __('New Joiner') }}</span>
                    <span class="badge bg-label-warning">SAL</span> <span class="text-muted me-2">{{ __('Salary Changed') }}</span>
                    <span class="badge bg-label-info">IBAN</span> <span class="text-muted me-2">{{ __('IBAN Changed') }}</span>
                    <span class="badge bg-label-primary">JOB</span> <span class="text-muted">{{ __('Job Title Changed') }}</span>
                </div>
            </div>
        @endif
        <div class="table-responsive {{ $reportType === 'deductions_penalties' ? '' : 'text-nowrap' }}">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        @foreach($availableColumns as $colKey => $colDef)
                            @if(!empty($selectedColumns[$colKey]))
                                <th class="{{ $colDef['class'] ?? '' }}" style="width: {{ $colDef['width'] ?? 'auto' }};">
                                    {{ $colDef['label'] }}
                                </th>
                            @endif
                        @endforeach
                    </tr>
                </thead>
                <tbody class="table-border-bottom-0">
                    @if($reportType === 'loans')
                        {{-- 1. Loans & Installments Report --}}
                        @forelse($records as $index => $row)
                            <tr>
                                @if(!empty($selectedColumns['index']))
                                    <td class="text-center text-muted small">
                                        {{ method_exists($records, 'firstItem') ? ($records->firstItem() + $index) : ($index + 1) }}
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['code']))
                                    <td><span class="badge bg-label-secondary font-monospace">{{ $row->employee->employee_code ?? '-' }}</span></td>
                                @endif
                                @if(!empty($selectedColumns['employee']))
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $row->employee->name ?? '-' }}</div>
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['job_title']))
                                    <td>{{ $row->employee->jobTitle->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['department']))
                                    <td>{{ $row->employee->department->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['branch']))
                                    <td>{{ $row->employee->primaryBranch->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['loan_type']))
                                    <td class="text-center">
                                        <span class="badge bg-label-primary">{{ $row->type?->label() ?? '-' }}</span>
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['start_date']))
                                    <td class="text-center font-monospace">{{ $row->start_date ? \Carbon\Carbon::parse($row->start_date)->format('Y-m-d') : '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['amount']))
                                    <td class="text-center font-monospace fw-bold">{{ number_format($row->amount, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['installments_count']))
                                    <td class="text-center">{{ $row->installments_count }}</td>
                                @endif
                                @if(!empty($selectedColumns['monthly_installment']))
                                    <td class="text-center font-monospace">{{ number_format($row->monthly_installment, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['total_paid']))
                                    <td class="text-center font-monospace text-success fw-semibold">{{ number_format($row->total_paid, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['remaining_amount']))
                                    <td class="text-center font-monospace text-danger fw-bold">{{ number_format($row->remaining_amount, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['status']))
                                    <td class="text-center">
                                        @if($row->status)
                                            <span class="badge {{ $row->status->badgeClass() }}">{{ $row->status->label() }}</span>
                                        @else
                                            <span class="badge bg-label-secondary">-</span>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="20" class="text-center py-5">
                                    <div class="d-flex flex-column align-items-center justify-content-center">
                                        <div class="avatar avatar-xl bg-label-secondary rounded-circle mb-3 p-3">
                                            <i class="bx bx-credit-card bx-lg"></i>
                                        </div>
                                        <h6 class="fw-bold mb-1 text-dark">{{ __('لا توجد سجلات سلف تطابق شروط الفلترة') }}</h6>
                                        <p class="text-muted small mb-0">{{ __('يرجى تغيير معايير البحث وإعادة المحاولة.') }}</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse

                    @elseif($reportType === 'rewards_penalties')
                        {{-- 2. Rewards & Penalties Report --}}
                        @forelse($records as $index => $row)
                            <tr>
                                @if(!empty($selectedColumns['index']))
                                    <td class="text-center text-muted small">
                                        {{ method_exists($records, 'firstItem') ? ($records->firstItem() + $index) : ($index + 1) }}
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['code']))
                                    <td><span class="badge bg-label-secondary font-monospace">{{ $row->employee->employee_code ?? '-' }}</span></td>
                                @endif
                                @if(!empty($selectedColumns['employee']))
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $row->employee->name ?? '-' }}</div>
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['job_title']))
                                    <td>{{ $row->employee->jobTitle->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['department']))
                                    <td>{{ $row->employee->department->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['branch']))
                                    <td>{{ $row->employee->primaryBranch->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['item_kind']))
                                    <td class="text-center">
                                        @if($row->item_kind === 'reward')
                                            <span class="badge bg-label-success"><i class="bx bx-plus me-1"></i> {{ __('مكافأة') }}</span>
                                        @else
                                            <span class="badge bg-label-danger"><i class="bx bx-minus me-1"></i> {{ __('جزاء') }}</span>
                                        @endif
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['date']))
                                    <td class="text-center font-monospace">{{ $row->date ? \Carbon\Carbon::parse($row->date)->format('Y-m-d') : '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['amount']))
                                    <td class="text-center font-monospace fw-bold {{ $row->item_kind === 'reward' ? 'text-success' : 'text-danger' }}">
                                        {{ $row->item_kind === 'reward' ? '+' : '-' }}{{ number_format($row->amount, 2) }}
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['type_name']))
                                    <td><span class="fw-semibold text-dark">{{ $row->type_name }}</span></td>
                                @endif
                                @if(!empty($selectedColumns['reason']))
                                    <td><small class="text-muted">{{ $row->reason ?: '-' }}</small></td>
                                @endif
                                @if(!empty($selectedColumns['status']))
                                    <td class="text-center">
                                        @if($row->status && method_exists($row->status, 'label'))
                                            <span class="badge {{ method_exists($row->status, 'badgeClass') ? $row->status->badgeClass() : 'bg-label-primary' }}">{{ $row->status->label() }}</span>
                                        @else
                                            <span class="badge bg-label-secondary">-</span>
                                        @endif
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['approved_by']))
                                    <td><small class="text-muted">{{ $row->approved_by }}</small></td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="20" class="text-center py-5">
                                    <div class="d-flex flex-column align-items-center justify-content-center">
                                        <div class="avatar avatar-xl bg-label-secondary rounded-circle mb-3 p-3">
                                            <i class="bx bx-badge-check bx-lg"></i>
                                        </div>
                                        <h6 class="fw-bold mb-1 text-dark">{{ __('لا توجد سجلات مكافآت أو جزاءات تطابق الفلترة') }}</h6>
                                        <p class="text-muted small mb-0">{{ __('يرجى تغيير نطاق التواريخ أو معايير الفلترة وإعادة المحاولة.') }}</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse

                    @elseif($reportType === 'deductions_penalties')
                        {{-- 3. Detailed Deductions & Penalties Report --}}
                        @forelse($records as $index => $row)
                            <tr class="deduction-summary-row">
                                @if(!empty($selectedColumns['index']))
                                    <td class="text-center text-muted small">
                                        {{ method_exists($records, 'firstItem') ? ($records->firstItem() + $index) : ($index + 1) }}
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['code']))
                                    <td><span class="badge bg-label-secondary font-monospace">{{ $row->employee_code }}</span></td>
                                @endif
                                @if(!empty($selectedColumns['employee']))
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $row->employee_name }}</div>
                                        <small class="text-muted">
                                            {{ $row->employee->jobTitle->name ?? '' }}
                                            @if($row->employee->department?->name)
                                                • {{ $row->employee->department->name }}
                                            @endif
                                        </small>
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['department']))
                                    <td>{{ $row->employee->department->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['branch']))
                                    <td>{{ $row->employee->primaryBranch->name ?? '-' }}</td>
                                @endif

                                {{-- Absence & Days --}}
                                @if(!empty($selectedColumns['absence']))
                                    <td style="min-width: 190px; white-space: normal;">
                                        @if($row->absence_count > 0)
                                            <div class="mb-1">
                                                <span class="badge bg-label-danger fw-bold">{{ $row->absence_count }} {{ __('يوم غياب') }}</span>
                                            </div>
                                            <div class="d-flex flex-wrap gap-1">
                                                @foreach($row->absence_days->take(3) as $absDay)
                                                    <span class="badge bg-light text-danger border border-danger-subtle font-monospace" style="font-size: 0.72rem;" title="{{ $absDay->date }} - {{ $absDay->day_name }}">
                                                        {{ \Carbon\Carbon::parse($absDay->date)->format('m-d') }} ({{ $absDay->day_name }})
                                                    </span>
                                                @endforeach
                                                @if($row->absence_count > 3)
                                                    <span class="badge bg-label-secondary" style="font-size: 0.7rem;">+{{ $row->absence_count - 3 }}</span>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-muted small">-</span>
                                        @endif
                                    </td>
                                @endif

                                {{-- Lateness Count & Minutes --}}
                                @if(!empty($selectedColumns['lateness']))
                                    <td style="min-width: 210px; white-space: normal;">
                                        @if($row->late_count > 0)
                                            <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                                                <span class="badge bg-label-warning fw-bold">{{ $row->late_count }} {{ __('مرة') }}</span>
                                                <span class="badge bg-warning text-dark font-monospace">{{ $row->total_late_minutes }} {{ __('دقيقة') }}</span>
                                            </div>
                                            <div class="d-flex flex-wrap gap-1">
                                                @foreach($row->late_details->take(3) as $lateItem)
                                                    <span class="badge bg-light text-dark border border-warning-subtle font-monospace" style="font-size: 0.72rem;" title="{{ $lateItem->date }} ({{ $lateItem->day_name }}) - {{ $lateItem->check_in }}">
                                                        {{ \Carbon\Carbon::parse($lateItem->date)->format('m-d') }}: {{ $lateItem->late_minutes }}د
                                                    </span>
                                                @endforeach
                                                @if($row->late_count > 3)
                                                    <span class="badge bg-label-secondary" style="font-size: 0.7rem;">+{{ $row->late_count - 3 }}</span>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-muted small">-</span>
                                        @endif
                                    </td>
                                @endif

                                {{-- Missing Fingerprint --}}
                                @if(!empty($selectedColumns['missing_punch']))
                                    <td style="min-width: 195px; white-space: normal;">
                                        @if($row->missing_punch_count > 0)
                                            <div class="mb-1">
                                                <span class="badge bg-label-info fw-bold">{{ $row->missing_punch_count }} {{ __('مرة') }}</span>
                                            </div>
                                            <div class="d-flex flex-wrap gap-1">
                                                @foreach($row->missing_punch_details->take(3) as $mp)
                                                    <span class="badge bg-light text-info border border-info-subtle" style="font-size: 0.72rem;" title="{{ $mp->date }} ({{ $mp->day_name }})">
                                                        {{ \Carbon\Carbon::parse($mp->date)->format('m-d') }} ({{ $mp->missing_type === 'check_out' ? __('انصراف') : ($mp->missing_type === 'check_in' ? __('حضور') : __('كلاهما')) }})
                                                    </span>
                                                @endforeach
                                                @if($row->missing_punch_count > 3)
                                                    <span class="badge bg-label-secondary" style="font-size: 0.7rem;">+{{ $row->missing_punch_count - 3 }}</span>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-muted small">-</span>
                                        @endif
                                    </td>
                                @endif

                                {{-- Penalties Details Summary --}}
                                @if(!empty($selectedColumns['penalties']))
                                    <td style="min-width: 240px; white-space: normal;">
                                        @if($row->penalties_count > 0)
                                            <div class="mb-1">
                                                <span class="badge bg-label-dark fw-bold">{{ $row->penalties_count }} {{ __('جزاء') }}</span>
                                            </div>
                                            <div class="vstack gap-1">
                                                @foreach($row->penalties_details->take(2) as $pen)
                                                    <div class="small border-start border-2 border-danger ps-2 py-0">
                                                        <span class="font-monospace text-muted">{{ \Carbon\Carbon::parse($pen->date)->format('m-d') }}</span>
                                                        <span class="fw-semibold text-dark">{{ $pen->type_name }}</span>
                                                        <span class="text-danger fw-bold font-monospace">({{ number_format($pen->amount, 2) }})</span>
                                                    </div>
                                                @endforeach
                                                @if($row->penalties_count > 2)
                                                    <small class="text-primary fw-semibold">+{{ $row->penalties_count - 2 }} {{ __('جزاءات أخرى في التفاصيل') }}</small>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-muted small">-</span>
                                        @endif
                                    </td>
                                @endif

                                {{-- Total Penalty Amount --}}
                                @if(!empty($selectedColumns['total_penalty_amount']))
                                    <td class="text-center font-monospace fw-bold {{ $row->penalties_total_amount > 0 ? 'text-danger' : 'text-muted' }}">
                                        {{ $row->penalties_total_amount > 0 ? '-' . number_format($row->penalties_total_amount, 2) : '-' }}
                                    </td>
                                @endif

                                {{-- Expand Details Action --}}
                                @if(!empty($selectedColumns['actions']))
                                    <td class="text-center">
                                        <button type="button"
                                                class="btn btn-sm btn-label-primary toggle-deduction-detail-btn"
                                                data-target="#emp-detail-{{ $row->employee_id }}"
                                                onclick="toggleDeductionDetail(this)">
                                            <i class="bx bx-chevron-down me-1"></i>{{ __('التفاصيل') }}
                                        </button>
                                    </td>
                                @endif
                            </tr>

                            {{-- Expandable Detailed Breakdown Row --}}
                            <tr id="emp-detail-{{ $row->employee_id }}" class="deduction-detail-row d-none" style="background-color: #f8fafc;">
                                <td colspan="20" class="p-3" style="white-space: normal;">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom">
                                        <div class="fw-bold text-dark">
                                            <i class="bx bx-id-card text-primary me-1"></i>
                                            {{ $row->employee_name }}
                                            <span class="badge bg-label-secondary font-monospace ms-1">{{ $row->employee_code }}</span>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2 small">
                                            <span class="badge bg-label-danger">{{ __('غياب:') }} {{ $row->absence_count }}</span>
                                            <span class="badge bg-label-warning">{{ __('تأخيرات:') }} {{ $row->late_count }} ({{ $row->total_late_minutes }} {{ __('د') }})</span>
                                            <span class="badge bg-label-info">{{ __('عدم بصمة:') }} {{ $row->missing_punch_count }}</span>
                                            <span class="badge bg-label-dark">{{ __('الجزاءات:') }} {{ $row->penalties_count }} ({{ number_format($row->penalties_total_amount, 2) }})</span>
                                        </div>
                                    </div>

                                    <div class="row g-3">
                                        {{-- 1. Absence Breakdown --}}
                                        <div class="col-md-6 col-xl-3">
                                            <div class="card border h-100 shadow-none">
                                                <div class="card-header py-2 px-3 bg-label-danger fw-bold small d-flex justify-content-between">
                                                    <span><i class="bx bx-user-x me-1"></i> {{ __('تفاصيل الغياب') }}</span>
                                                    <span>{{ $row->absence_count }}</span>
                                                </div>
                                                <div class="card-body p-0">
                                                    @if($row->absence_days->isNotEmpty())
                                                        <div class="table-responsive">
                                                            <table class="table table-sm table-borderless mb-0 small">
                                                                <thead class="table-light">
                                                                    <tr>
                                                                        <th>{{ __('التاريخ') }}</th>
                                                                        <th>{{ __('اليوم') }}</th>
                                                                        <th>{{ __('ملاحظة') }}</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    @foreach($row->absence_days as $abs)
                                                                        <tr class="border-top">
                                                                            <td class="font-monospace">{{ $abs->date }}</td>
                                                                            <td>{{ $abs->day_name }}</td>
                                                                            <td class="text-muted">{{ $abs->reason }}</td>
                                                                        </tr>
                                                                    @endforeach
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    @else
                                                        <div class="p-3 text-center text-muted small">{{ __('لا يوجد غياب') }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>

                                        {{-- 2. Lateness Breakdown --}}
                                        <div class="col-md-6 col-xl-3">
                                            <div class="card border h-100 shadow-none">
                                                <div class="card-header py-2 px-3 bg-label-warning fw-bold small d-flex justify-content-between">
                                                    <span><i class="bx bx-time-five me-1"></i> {{ __('تفاصيل التأخيرات') }}</span>
                                                    <span>{{ $row->late_count }} ({{ $row->total_late_minutes }} {{ __('د') }})</span>
                                                </div>
                                                <div class="card-body p-0">
                                                    @if($row->late_details->isNotEmpty())
                                                        <div class="table-responsive">
                                                            <table class="table table-sm table-borderless mb-0 small">
                                                                <thead class="table-light">
                                                                    <tr>
                                                                        <th>{{ __('التاريخ') }}</th>
                                                                        <th>{{ __('اليوم') }}</th>
                                                                        <th>{{ __('الحضور') }}</th>
                                                                        <th class="text-center">{{ __('التأخير') }}</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    @foreach($row->late_details as $lt)
                                                                        <tr class="border-top">
                                                                            <td class="font-monospace">{{ $lt->date }}</td>
                                                                            <td>{{ $lt->day_name }}</td>
                                                                            <td class="font-monospace">{{ $lt->check_in }}</td>
                                                                            <td class="text-center fw-bold text-warning">{{ $lt->late_minutes }} {{ __('د') }}</td>
                                                                        </tr>
                                                                    @endforeach
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    @else
                                                        <div class="p-3 text-center text-muted small">{{ __('لا توجد تأخيرات') }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>

                                        {{-- 3. Missing Punch Breakdown --}}
                                        <div class="col-md-6 col-xl-3">
                                            <div class="card border h-100 shadow-none">
                                                <div class="card-header py-2 px-3 bg-label-info fw-bold small d-flex justify-content-between">
                                                    <span><i class="bx bx-fingerprint me-1"></i> {{ __('تفاصيل عدم البصمة') }}</span>
                                                    <span>{{ $row->missing_punch_count }}</span>
                                                </div>
                                                <div class="card-body p-0">
                                                    @if($row->missing_punch_details->isNotEmpty())
                                                        <div class="table-responsive">
                                                            <table class="table table-sm table-borderless mb-0 small">
                                                                <thead class="table-light">
                                                                    <tr>
                                                                        <th>{{ __('التاريخ') }}</th>
                                                                        <th>{{ __('اليوم') }}</th>
                                                                        <th>{{ __('الحالة') }}</th>
                                                                        <th>{{ __('المسجل') }}</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    @foreach($row->missing_punch_details as $mp)
                                                                        <tr class="border-top">
                                                                            <td class="font-monospace">{{ $mp->date }}</td>
                                                                            <td>{{ $mp->day_name }}</td>
                                                                            <td class="text-info fw-semibold">{{ $mp->missing_label }}</td>
                                                                            <td class="font-monospace text-muted">
                                                                                {{ $mp->check_in ? __('د:') . $mp->check_in : '' }}
                                                                                {{ $mp->check_out ? __('خ:') . $mp->check_out : '' }}
                                                                                {{ (!$mp->check_in && !$mp->check_out) ? '-' : '' }}
                                                                            </td>
                                                                        </tr>
                                                                    @endforeach
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    @else
                                                        <div class="p-3 text-center text-muted small">{{ __('لا توجد حالات عدم بصمة') }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>

                                        {{-- 4. Penalties Breakdown --}}
                                        <div class="col-md-6 col-xl-3">
                                            <div class="card border h-100 shadow-none">
                                                <div class="card-header py-2 px-3 bg-label-dark fw-bold small d-flex justify-content-between">
                                                    <span><i class="bx bx-error-circle me-1"></i> {{ __('تفاصيل الجزاءات') }}</span>
                                                    <span class="text-danger">{{ number_format($row->penalties_total_amount, 2) }}</span>
                                                </div>
                                                <div class="card-body p-0">
                                                    @if($row->penalties_details->isNotEmpty())
                                                        <div class="vstack divide-y">
                                                            @foreach($row->penalties_details as $pen)
                                                                <div class="p-2 border-top small">
                                                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                                                        <span class="font-monospace fw-semibold text-dark">{{ $pen->date }} ({{ $pen->day_name }})</span>
                                                                        <span class="badge {{ $pen->status_badge }}">{{ $pen->status_label }}</span>
                                                                    </div>
                                                                    <div class="d-flex justify-content-between align-items-center">
                                                                        <span class="fw-bold text-primary">{{ $pen->type_name }}</span>
                                                                        <span class="fw-bold text-danger font-monospace">-{{ number_format($pen->amount, 2) }}</span>
                                                                    </div>
                                                                    <div class="text-muted mt-1" style="font-size: 0.75rem;">
                                                                        <span class="badge bg-light text-dark border me-1">{{ $pen->calculation_summary }}</span>
                                                                        {{ $pen->reason }}
                                                                    </div>
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    @else
                                                        <div class="p-3 text-center text-muted small">{{ __('لا توجد جزاءات') }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="20" class="text-center py-5">
                                    <div class="d-flex flex-column align-items-center justify-content-center">
                                        <div class="avatar avatar-xl bg-label-secondary rounded-circle mb-3 p-3">
                                            <i class="bx bx-calendar-exclamation bx-lg"></i>
                                        </div>
                                        <h6 class="fw-bold mb-1 text-dark">{{ __('لا توجد سجلات خصومات أو جزاءات تطابق معايير الفلترة') }}</h6>
                                        <p class="text-muted small mb-0">{{ __('يرجى تغيير الشهر أو نطاق الأيام أو معايير التصفية وإعادة المحاولة.') }}</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse

                    @elseif($reportType === 'eos')
                        {{-- 3. End of Service Provisions Report --}}
                        @forelse($records as $index => $row)
                            <tr>
                                @if(!empty($selectedColumns['index']))
                                    <td class="text-center text-muted small">
                                        {{ method_exists($records, 'firstItem') ? ($records->firstItem() + $index) : ($index + 1) }}
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['code']))
                                    <td><span class="badge bg-label-secondary font-monospace">{{ $row->employee->employee_code ?? '-' }}</span></td>
                                @endif
                                @if(!empty($selectedColumns['employee']))
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $row->employee->name ?? '-' }}</div>
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['job_title']))
                                    <td>{{ $row->employee->jobTitle->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['department']))
                                    <td>{{ $row->employee->department->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['branch']))
                                    <td>{{ $row->employee->primaryBranch->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['hire_date']))
                                    <td class="text-center font-monospace">{{ $row->hire_date }}</td>
                                @endif
                                @if(!empty($selectedColumns['service_duration']))
                                    <td class="text-center font-monospace fw-semibold text-dark">{{ $row->service_duration_text }}</td>
                                @endif
                                @if(!empty($selectedColumns['monthly_salary']))
                                    <td class="text-center font-monospace">{{ number_format($row->monthly_salary, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['tier1_provision']))
                                    <td class="text-center font-monospace text-muted">{{ number_format($row->tier1_provision, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['tier2_provision']))
                                    <td class="text-center font-monospace text-muted">{{ number_format($row->tier2_provision, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['total_eos_provision']))
                                    <td class="text-center font-monospace fw-bold text-primary fs-6">
                                        {{ number_format($row->total_eos_provision, 2) }}
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="20" class="text-center py-5">
                                    <div class="d-flex flex-column align-items-center justify-content-center">
                                        <div class="avatar avatar-xl bg-label-secondary rounded-circle mb-3 p-3">
                                            <i class="bx bx-shield-quarter bx-lg"></i>
                                        </div>
                                        <h6 class="fw-bold mb-1 text-dark">{{ __('لا توجد سجلات موظفين لاحتساب مخصص نهاية الخدمة') }}</h6>
                                        <p class="text-muted small mb-0">{{ __('يرجى التحقق من بيانات التعيين والرواتب وإعادة المحاولة.') }}</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse

                    @else
                        {{-- 4. Monthly Payroll Sheet --}}
                        @forelse($records as $index => $row)
                            @php
                                $changeFlags = $row->change_flags ?? [];
                                $changeHighlights = $row->change_highlights ?? [];
                                $rowClass = '';
                                if (!empty($changeFlags['new'])) {
                                    $rowClass = 'table-success';
                                } elseif (!empty($changeFlags)) {
                                    $rowClass = 'table-warning';
                                }
                            @endphp
                            <tr class="{{ $rowClass }}" style="--bs-table-bg-state: {{ !empty($changeFlags['new']) ? 'rgba(113, 221, 55, 0.08)' : (!empty($changeFlags) ? 'rgba(255, 171, 0, 0.08)' : 'transparent') }};">
                                @if(!empty($selectedColumns['index']))
                                    <td class="text-center text-muted small">
                                        {{ method_exists($records, 'firstItem') ? ($records->firstItem() + $index) : ($index + 1) }}
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['code']))
                                    <td><span class="badge bg-label-secondary font-monospace">{{ $row->employee->employee_code ?? '-' }}</span></td>
                                @endif
                                @if(!empty($selectedColumns['employee']))
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $row->employee->name ?? '-' }}</div>
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['changes']))
                                    <td class="text-center">
                                        @if(!empty($changeFlags))
                                            <div class="d-inline-flex flex-wrap justify-content-center gap-1">
                                                @foreach($changeFlags as $flag)
                                                    <span class="badge {{ $flag['class'] }}" title="{{ $flag['title'] }}">{{ $flag['code'] }}</span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-muted small">-</span>
                                        @endif
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['job_title']))
                                    <td class="{{ isset($changeHighlights['job_title']) ? 'fw-semibold text-primary' : '' }}" title="{{ $changeHighlights['job_title'] ?? '' }}">{{ $row->employee->jobTitle->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['department']))
                                    <td>{{ $row->employee->department->name ?? '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['branch']))
                                    <td>
                                        @if($row->employee?->is_head_office)
                                            <span class="badge bg-label-info">{{ __('Head Office') }}</span>
                                        @else
                                            {{ $row->employee->primaryBranch->name ?? '-' }}
                                        @endif
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['iban']))
                                    <td class="text-center font-monospace {{ isset($changeHighlights['iban']) ? 'fw-bold text-info' : '' }}" dir="ltr" title="{{ $changeHighlights['iban'] ?? '' }}">{{ $row->iban ?: ($row->employee->iban ?? '-') }}</td>
                                @endif
                                @if(!empty($selectedColumns['hire_date']))
                                    <td class="text-center font-monospace {{ !empty($changeFlags['new']) ? 'fw-bold text-success' : '' }}" dir="ltr">{{ $row->employee?->hire_date ? \Carbon\Carbon::parse($row->employee->hire_date)->format('Y-m-d') : '-' }}</td>
                                @endif
                                @if(!empty($selectedColumns['basic_salary']))
                                    <td class="text-center font-monospace {{ isset($changeHighlights['basic_salary']) ? 'fw-bold text-warning' : '' }}" title="{{ $changeHighlights['basic_salary'] ?? '' }}">{{ number_format($row->basic_salary, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['allowances']))
                                    <td class="text-center font-monospace text-info">{{ number_format($row->allowances_amount, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['overtime']))
                                    <td class="text-center font-monospace">{{ number_format($row->overtime_amount, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['rewards']))
                                    <td class="text-center font-monospace text-success">{{ number_format($row->rewards_amount, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['gross_salary']))
                                    <td class="text-center font-monospace fw-bold text-dark">{{ number_format($row->gross_salary, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['late_deduction']))
                                    <td class="text-center font-monospace text-danger">{{ number_format($row->late_deduction, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['absence_deduction']))
                                    <td class="text-center font-monospace text-danger">{{ number_format($row->absence_deduction, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['loans_deduction']))
                                    <td class="text-center font-monospace text-danger">{{ number_format($row->loans_deduction, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['penalties_deduction']))
                                    <td class="text-center font-monospace text-danger">{{ number_format($row->penalties_deduction, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['insurance_deduction']))
                                    <td class="text-center font-monospace text-danger">{{ number_format($row->insurance_deduction, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['total_deductions']))
                                    <td class="text-center font-monospace fw-bold text-danger">{{ number_format($row->total_deductions, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['net_salary']))
                                    <td class="text-center font-monospace fw-bold text-success fs-6">{{ number_format($row->net_salary, 2) }}</td>
                                @endif
                                @if(!empty($selectedColumns['payment_status']))
                                    <td class="text-center">
                                        @if($row->payment_status)
                                            <span class="badge {{ $row->payment_status->badgeClass() }}">{{ $row->payment_status->label() }}</span>
                                        @else
                                            <span class="badge bg-label-secondary">-</span>
                                        @endif
                                    </td>
                                @endif
                                @if(!empty($selectedColumns['actions']))
                                    <td class="text-center">
                                        <a href="{{ route('hr.reports.payrolls.payslip', $row->id) }}" target="_blank" class="btn btn-icon btn-sm btn-label-primary" title="{{ __('طباعة قسيمة الراتب') }}">
                                            <i class="bx bx-receipt"></i>
                                        </a>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="20" class="text-center py-5">
                                    <div class="d-flex flex-column align-items-center justify-content-center">
                                        <div class="avatar avatar-xl bg-label-secondary rounded-circle mb-3 p-3">
                                            <i class="bx bx-spreadsheet bx-lg"></i>
                                        </div>
                                        <h6 class="fw-bold mb-1 text-dark">{{ __('لا توجد سجلات مسير رواتب تطابق معايير الفلترة') }}</h6>
                                        <p class="text-muted small mb-0">{{ __('يرجى تغيير الشهر أو معايير الفلترة وإعادة المحاولة.') }}</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    @endif
                </tbody>
            </table>
        </div>

        @include('hr::reports._pagination', ['records' => $records])
    </div>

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
            const day = now.getDay();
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

        if (startInput._flatpickr) {
            startInput._flatpickr.setDate(startVal, true);
        }
        if (endInput._flatpickr) {
            endInput._flatpickr.setDate(endVal, true);
        }

        const monthInput = document.getElementById('deductions_month');
        if (monthInput && startVal.length >= 7) {
            const newMonth = startVal.substring(0, 7);
            monthInput.value = newMonth;
            if (window.jQuery && jQuery(monthInput).hasClass('select2-hidden-accessible')) {
                jQuery(monthInput).val(newMonth).trigger('change.select2');
            }
        }

        const filterForm = document.getElementById('payrollFilterForm');
        if (filterForm) {
            filterForm.submit();
        }
    };

    // Sync Month selector -> Start/End Date inputs when user picks a month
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

            if (startInput._flatpickr) {
                startInput._flatpickr.setDate(firstDay, true);
            }
            if (endInput._flatpickr) {
                endInput._flatpickr.setDate(lastDay, true);
            }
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

    window.toggleDeductionDetail = function(btn) {
        const targetSelector = btn.getAttribute('data-target');
        const row = document.querySelector(targetSelector);
        if (!row) return;

        const isHidden = row.classList.contains('d-none');
        row.classList.toggle('d-none', !isHidden);
        const icon = btn.querySelector('i');
        if (icon) {
            icon.className = isHidden ? 'bx bx-chevron-up me-1' : 'bx bx-chevron-down me-1';
        }
    };

    window.toggleAllDeductionDetails = function() {
        const detailRows = document.querySelectorAll('.deduction-detail-row');
        const toggleBtn = document.getElementById('toggleAllDetailsBtn');
        if (!detailRows.length) return;

        const anyHidden = Array.from(detailRows).some(r => r.classList.contains('d-none'));
        detailRows.forEach(r => r.classList.toggle('d-none', !anyHidden));

        document.querySelectorAll('.toggle-deduction-detail-btn i').forEach(icon => {
            icon.className = anyHidden ? 'bx bx-chevron-up me-1' : 'bx bx-chevron-down me-1';
        });

        if (toggleBtn) {
            const label = toggleBtn.querySelector('span');
            const icon = toggleBtn.querySelector('i');
            if (label) {
                label.textContent = anyHidden ? '{{ __("طي جميع التفاصيل") }}' : '{{ __("توسيع جميع التفاصيل") }}';
            }
            if (icon) {
                icon.className = anyHidden ? 'bx bx-collapse-vertical me-1' : 'bx bx-expand-vertical me-1';
            }
        }
    };
</script>
@endsection

@endsection
