@extends('layouts/contentNavbarLayout')

@section('title', __('Dashboard') . ' - ' . config('variables.templateName'))

@section('vendor-style')
    @vite('resources/assets/vendor/libs/apex-charts/apex-charts.scss')
@endsection

@section('vendor-script')
    <script src="{{ asset('assets/vendor/libs/apex-charts/apexcharts.js') }}"></script>
    @vite('resources/assets/vendor/libs/apex-charts/apexcharts.js')
@endsection

@section('content')
<!-- ========================================================
     1. WELCOME BANNER & TOP EXECUTIVE SUMMARY
     ======================================================== -->
<div class="row g-3 mb-4">
    <!-- Welcome Card -->
    <div class="col-12 col-xxl-8">
        <div class="card h-100 border-0 shadow-sm overflow-hidden erp-hero-card">
            <div class="d-flex align-items-center row h-100 g-0">
                <div class="col-12 col-sm-7">
                    <div class="card-body p-4">
                        <span class="badge bg-label-primary rounded-pill mb-2 px-3 py-1 d-inline-flex align-items-center gap-2">
                            <span class="erp-live-dot"></span>
                            <span>{{ __('System Overview') }}</span>
                        </span>
                        <h4 class="card-title fw-bold text-primary mb-2">
                            {{ __('Welcome back') }}, {{ $user->name }}! 👋
                        </h4>
                        <p class="text-muted mb-3" style="line-height: 1.6;">
                            {{ __('A comprehensive dashboard for managing academic, financial, administrative, and inventory operations.') }}
                        </p>
                        <div class="d-flex flex-wrap align-items-center gap-2 pt-1">
                            <span class="badge bg-label-primary rounded-pill px-3 py-2 fw-medium">
                                <i class="bx bx-buildings me-1"></i><strong>{{ $stats['branches'] }}</strong> {{ __('Branches') }}
                            </span>
                            <span class="badge bg-label-success rounded-pill px-3 py-2 fw-medium">
                                <i class="bx bx-layer me-1"></i><strong>{{ $stats['stages'] }}</strong> {{ __('Academic Stages') }}
                            </span>
                            <span class="badge bg-label-info rounded-pill px-3 py-2 fw-medium">
                                <i class="bx bx-chalkboard me-1"></i><strong>{{ $stats['classes'] }}</strong> {{ __('Classes') }}
                            </span>
                            <span class="badge bg-label-warning rounded-pill px-3 py-2 fw-medium">
                                <i class="bx bx-shield-quarter me-1"></i><strong>{{ $stats['activity_logs'] }}</strong> {{ __('Audit Logs') }}
                            </span>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-5 text-center text-sm-end d-none d-sm-block">
                    <div class="card-body pb-0 px-4">
                        <img src="{{ asset('assets/img/illustrations/man-with-laptop.png') }}" height="160" alt="Dashboard Illustration" />
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Top 2 Quick Executive Metrics -->
    <div class="col-12 col-xxl-4">
        <div class="row g-3 h-100">
            <!-- Staff & Employees -->
            <div class="col-12 col-sm-6 col-xxl-12">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex align-items-center justify-content-between gap-2 p-3 p-md-4">
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge bg-label-primary rounded p-1">
                                    <i class="bx bx-user-pin fs-5"></i>
                                </span>
                                <span class="text-muted small fw-medium">{{ __('Staff & Employees') }}</span>
                            </div>
                            <h3 class="mb-1 fw-bold text-heading">{{ number_format($stats['employees']) }}</h3>
                            <small class="text-primary fw-semibold">{{ $stats['departments'] }} {{ __('Departments') }} • {{ number_format($stats['attendances']) }} {{ __('Attendances') }}</small>
                        </div>
                        <div id="staffSparklineChart" class="erp-kpi-sparkline"></div>
                    </div>
                </div>
            </div>

            <!-- Financial Accounts & Ledger -->
            <div class="col-12 col-sm-6 col-xxl-12">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex align-items-center justify-content-between gap-2 p-3 p-md-4">
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge bg-label-success rounded p-1">
                                    <i class="bx bx-book-bookmark fs-5"></i>
                                </span>
                                <span class="text-muted small fw-medium">{{ __('Chart of Accounts') }}</span>
                            </div>
                            <h3 class="mb-1 fw-bold text-success">{{ number_format($stats['accounts']) }}</h3>
                            <small class="text-success fw-semibold">{{ $stats['cash_accounts'] }} {{ __('Cash Accounts') }} • {{ $stats['journals'] }} {{ __('Journals') }}</small>
                        </div>
                        <div id="accountsSparklineChart" class="erp-kpi-sparkline"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================
     2. FOUR MASTER PILLARS / SECTORS OF THE ERP
     ======================================================== -->
<div class="row g-3 mb-4">
    <!-- 1. Financial & Accounting Sector -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-label-success rounded p-2">
                            <i class="bx bx-dollar-circle fs-4"></i>
                        </span>
                        <span class="fw-bold text-heading">{{ __('Financial Management') }}</span>
                    </div>
                    @if(Route::has('accounting.dashboard'))
                        <a href="{{ route('accounting.dashboard') }}" class="text-muted">
                            <i class="bx bx-chevron-left align-middle fs-4"></i>
                        </a>
                    @endif
                </div>
                <div class="mb-3">
                    <span class="text-muted small d-block">{{ __('Total Collected Fees') }}</span>
                    <h4 class="mb-0 fw-bold text-success">{{ number_format($stats['collected_fees'], 2) }}</h4>
                    <div class="progress mt-2" style="height: 6px;">
                        <div class="progress-bar bg-success" role="progressbar" style="width: {{ min(100, $stats['collection_rate']) }}%"></div>
                    </div>
                    <div class="d-flex justify-content-between text-muted small mt-1">
                        <span>{{ number_format($stats['collection_rate'], 1) }}% {{ __('Collected') }}</span>
                        <span>{{ number_format($stats['total_fees'], 0) }} {{ __('Total') }}</span>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                    <span class="badge bg-label-secondary small">{{ $stats['accounts'] }} {{ __('Accounts') }}</span>
                    <span class="badge bg-label-secondary small">{{ $stats['cash_accounts'] }} {{ __('Cash') }}</span>
                    <span class="badge bg-label-secondary small">{{ $stats['cost_centers'] }} {{ __('Cost Centers') }}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. HR & Workforce Sector -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-label-primary rounded p-2">
                            <i class="bx bx-group fs-4"></i>
                        </span>
                        <span class="fw-bold text-heading">{{ __('Human Resources') }}</span>
                    </div>
                    @if(Route::has('hr.dashboard'))
                        <a href="{{ route('hr.dashboard') }}" class="text-muted">
                            <i class="bx bx-chevron-left align-middle fs-4"></i>
                        </a>
                    @endif
                </div>
                <div class="mb-3">
                    <span class="text-muted small d-block">{{ __('Total Employees') }}</span>
                    <h4 class="mb-0 fw-bold text-primary">{{ number_format($stats['employees']) }}</h4>
                    <div class="d-flex align-items-center justify-content-between text-muted small mt-2">
                        <span><i class="bx bx-check-circle text-success me-1"></i>{{ number_format($stats['attendances']) }} {{ __('Attendances') }}</span>
                        <span><i class="bx bx-time text-warning me-1"></i>{{ $stats['leave_requests'] }} {{ __('Leaves') }}</span>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                    <span class="badge bg-label-secondary small">{{ $stats['departments'] }} {{ __('Departments') }}</span>
                    <span class="badge bg-label-secondary small">{{ $stats['job_titles'] }} {{ __('Job Titles') }}</span>
                    <span class="badge bg-label-secondary small">{{ $stats['loans'] }} {{ __('Loans') }}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Academic & Educational Sector -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-label-info rounded p-2">
                            <i class="bx bxs-graduation fs-4"></i>
                        </span>
                        <span class="fw-bold text-heading">{{ __('Academic Sector') }}</span>
                    </div>
                    <a href="{{ route('academic.dashboard') }}" class="text-muted">
                        <i class="bx bx-chevron-left align-middle fs-4"></i>
                    </a>
                </div>
                <div class="mb-3">
                    <span class="text-muted small d-block">{{ __('Classes & Stages') }}</span>
                    <h4 class="mb-0 fw-bold text-info">{{ $stats['classes'] }} <small class="text-muted fs-6">{{ __('Classes') }}</small></h4>
                    <div class="d-flex align-items-center justify-content-between text-muted small mt-2">
                        <span>{{ $stats['stages'] }} {{ __('Academic Stages') }}</span>
                        <span>{{ $stats['students'] }} {{ __('Students') }}</span>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                    <span class="badge bg-label-secondary small">{{ $stats['subjects'] }} {{ __('Subjects') }}</span>
                    <span class="badge bg-label-secondary small">{{ $stats['lessons'] }} {{ __('Lessons') }}</span>
                    <span class="badge bg-label-secondary small">{{ $stats['monthly_plans'] + $stats['weekly_plans'] }} {{ __('Plans') }}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- 4. Inventory, Facilities & System -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-label-warning rounded p-2">
                            <i class="bx bx-cube fs-4"></i>
                        </span>
                        <span class="fw-bold text-heading">{{ __('Inventory & Logistics') }}</span>
                    </div>
                    <a href="{{ route('inventory.dashboard') }}" class="text-muted">
                        <i class="bx bx-chevron-left align-middle fs-4"></i>
                    </a>
                </div>
                <div class="mb-3">
                    <span class="text-muted small d-block">{{ __('Warehouses & Stock') }}</span>
                    <h4 class="mb-0 fw-bold text-warning">{{ $stats['warehouses'] }} <small class="text-muted fs-6">{{ __('Warehouses') }}</small></h4>
                    <div class="d-flex align-items-center justify-content-between text-muted small mt-2">
                        <span>{{ $stats['categories'] }} {{ __('Categories') }}</span>
                        <span>{{ $stats['units'] }} {{ __('Units') }}</span>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                    <span class="badge bg-label-secondary small">{{ $stats['branches'] }} {{ __('Branches') }}</span>
                    <span class="badge bg-label-secondary small">{{ $stats['users'] }} {{ __('Users') }}</span>
                    <span class="badge bg-label-secondary small">{{ $stats['roles'] }} {{ __('Roles') }}</span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================
     3. VISUAL ANALYTICS (APEXCHARTS ROW 1)
     ======================================================== -->
<div class="row g-3 mb-4">
    <!-- Employees by Department Chart -->
    <div class="col-12 col-lg-7">
        <div class="card h-100 border-0 shadow-sm erp-chart-card">
            <div class="card-header bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="bx bx-buildings text-primary fs-5"></i>
                    <h5 class="mb-0 fw-bold text-heading">{{ __('Employees by Department') }}</h5>
                    <span class="badge bg-label-primary rounded-pill">{{ count($departmentsList) }} {{ __('Departments') }}</span>
                </div>
                <div class="erp-chart-switcher" id="deptsChartSwitcher" role="group" aria-label="Chart Type">
                    <button type="button" class="erp-chart-tab active" data-chart-type="area" title="{{ __('Curve') }}">
                        <i class="bx bx-line-chart"></i>
                    </button>
                    <button type="button" class="erp-chart-tab" data-chart-type="bar" title="{{ __('Bars') }}">
                        <i class="bx bx-bar-chart-alt-2"></i>
                    </button>
                    <button type="button" class="erp-chart-tab" data-chart-type="line" title="{{ __('Line') }}">
                        <i class="bx bx-trending-up"></i>
                    </button>
                </div>
            </div>
            <div class="card-body d-flex flex-column justify-content-center">
                <div id="departmentsBarChart" style="min-height: 390px;"></div>
            </div>
        </div>
    </div>

    <!-- Classes by Academic Stage Concentric Rings / Donut Chart -->
    <div class="col-12 col-lg-5">
        <div class="card h-100 border-0 shadow-sm erp-chart-card">
            <div class="card-header bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="bx bx-doughnut-chart text-info fs-5"></i>
                    <h5 class="mb-0 fw-bold text-heading">{{ __('Classes by Academic Stage') }}</h5>
                    <span class="badge bg-label-info rounded-pill">{{ $stats['classes'] }} {{ __('Classes') }}</span>
                </div>
                <div class="erp-chart-switcher" id="stagesChartSwitcher" role="group" aria-label="Stage Chart Type">
                    <button type="button" class="erp-chart-tab active" data-stage-type="radialBar" title="{{ __('Rings') }}">
                        <i class="bx bx-bullseye"></i>
                    </button>
                    <button type="button" class="erp-chart-tab" data-stage-type="donut" title="{{ __('Donut') }}">
                        <i class="bx bx-pie-chart-alt"></i>
                    </button>
                </div>
            </div>
            <div class="card-body d-flex flex-column justify-content-center">
                <div id="stagesDonutChart" class="mb-2" style="min-height: 345px;"></div>
                <div class="row text-center mt-3 pt-2 border-top g-2">
                    <div class="col-6">
                        <span class="text-muted small d-block">{{ __('Academic Stages') }}</span>
                        <strong class="text-primary small">{{ $stats['stages'] }}</strong>
                    </div>
                    <div class="col-6">
                        <span class="text-muted small d-block">{{ __('Total Classes') }}</span>
                        <strong class="text-info small">{{ $stats['classes'] }}</strong>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================
     4. VISUAL ANALYTICS (APEXCHARTS ROW 2)
     ======================================================== -->
<div class="row g-3 mb-4">
    <!-- Fee Structure by Fee Type (Highlighted Peak Bars + Target Line) -->
    <div class="col-12 col-lg-6">
        <div class="card h-100 border-0 shadow-sm erp-chart-card">
            <div class="card-header bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="bx bx-receipt text-success fs-5"></i>
                    <h5 class="mb-0 fw-bold text-heading">{{ __('Fee Structure by Category') }}</h5>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="erp-chart-switcher" id="feeChartSwitcher" role="group" aria-label="Chart Type">
                        <button type="button" class="erp-chart-tab active" data-chart-type="bar" title="{{ __('Peak Bars') }}">
                            <i class="bx bx-bar-chart-alt-2"></i>
                        </button>
                        <button type="button" class="erp-chart-tab" data-chart-type="area" title="{{ __('Curve') }}">
                            <i class="bx bx-line-chart"></i>
                        </button>
                    </div>
                    <a href="{{ route('academic.fee-statistics.index') }}" class="btn btn-sm btn-label-success">
                        {{ __('Details') }}
                    </a>
                </div>
            </div>
            <div class="card-body">
                <div id="feeTypesBarChart" style="min-height: 270px;"></div>
            </div>
        </div>
    </div>

    <!-- System Operational Distribution (Donut + Ranked Progress Breakdown) -->
    <div class="col-12 col-lg-6">
        <div class="card h-100 border-0 shadow-sm erp-chart-card">
            <div class="card-header bg-transparent d-flex justify-content-between align-items-center py-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="bx bx-doughnut-chart text-warning fs-5"></i>
                    <h5 class="mb-0 fw-bold text-heading">{{ __('System Record Distribution') }}</h5>
                </div>
                <span class="badge bg-label-warning rounded-pill d-inline-flex align-items-center gap-1">
                    <span class="erp-live-dot"></span>
                    <span>{{ __('Live Core Records') }}</span>
                </span>
            </div>
            <div class="card-body">
                <div class="row align-items-center g-3">
                    <div class="col-12 col-md-6">
                        <div id="systemDistributionDonutChart" style="min-height: 250px;"></div>
                    </div>
                    <div class="col-12 col-md-6">
                        @php
                            $sysSeries = $chartData['system_distribution_chart']['series'] ?? [];
                            $sysLabels = $chartData['system_distribution_chart']['labels'] ?? [];
                            $sysTotal = max(1, array_sum($sysSeries));
                            $sysPalette = ['#10b981', '#6366f1', '#06b6d4', '#f59e0b', '#14b8a6', '#8b5cf6'];
                        @endphp
                        <div class="erp-progress-list">
                            @foreach($sysLabels as $idx => $label)
                                @php
                                    $val = $sysSeries[$idx] ?? 0;
                                    $pct = round(($val / $sysTotal) * 100, 1);
                                    $clr = $sysPalette[$idx % count($sysPalette)];
                                @endphp
                                <div class="erp-progress-item">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="d-flex align-items-center gap-2 small fw-semibold text-heading">
                                            <span class="erp-progress-dot" style="background-color: {{ $clr }};"></span>
                                            <span>{{ $label }}</span>
                                        </span>
                                        <span class="small fw-bold" style="color: {{ $clr }};">{{ number_format($val) }} <span class="text-muted fw-normal">({{ $pct }}%)</span></span>
                                    </div>
                                    <div class="progress" style="height: 5px;">
                                        <div class="progress-bar" role="progressbar" style="width: {{ min(100, $pct) }}%; background-color: {{ $clr }};"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================
     4B. 3D ISOMETRIC OPERATIONS & VOLUME MATRIX (VUEXY / 3D)
     ======================================================== -->
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm erp-chart-card">
            <div class="card-header bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-label-warning rounded p-2">
                        <i class="bx bx-cube-alt fs-5"></i>
                    </span>
                    <div>
                        <h5 class="mb-0 fw-bold text-heading">{{ __('System Operations 3D Matrix') }}</h5>
                        <small class="text-muted">{{ __('Interactive isometric overview across departments, stages, fees & core records') }}</small>
                    </div>
                </div>
                <div class="erp-chart-switcher" id="isoMatrixSwitcher" role="group" aria-label="Matrix View">
                    <button type="button" class="erp-chart-tab active" data-iso-mode="3d">
                        <i class="bx bx-cube"></i> <span>{{ __('3D') }}</span>
                    </button>
                    <button type="button" class="erp-chart-tab" data-iso-mode="grid">
                        <i class="bx bx-grid-alt"></i> <span>{{ __('Grid') }}</span>
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div class="erp-iso-wrap">
                    <canvas id="isoOperationsCanvas" class="erp-iso-canvas"></canvas>
                    <div id="isoOperationsTooltip" class="erp-iso-tooltip"></div>
                </div>
                <div id="isoOperationsGrid" class="erp-dot-grid d-none"></div>
                <div class="erp-iso-legend pt-2 mt-2 border-top">
                    <span><i class="bx bx-pointer me-1"></i>{{ __('Hover a 3D cylinder for details') }}</span>
                    <div class="d-flex align-items-center gap-2">
                        <span>{{ __('Less') }}</span>
                        <div class="erp-iso-legend-dots">
                            <span style="background:#ffedd5;"></span>
                            <span style="background:#fdba74;"></span>
                            <span style="background:#fb923c;"></span>
                            <span style="background:#f97316;"></span>
                            <span style="background:#ea580c;"></span>
                        </div>
                        <span>{{ __('More') }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================
     5. RECENT SYSTEM AUDIT & OPERATIONS LOG
     ======================================================== -->
@if(!empty($recentActivities) && count($recentActivities) > 0)
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center py-3">
        <div class="d-flex align-items-center gap-2">
            <i class="bx bx-history text-primary fs-5"></i>
            <h5 class="mb-0 fw-bold text-heading">{{ __('Recent System Activity & Audit Trail') }}</h5>
        </div>
        <span class="badge bg-label-primary">{{ number_format($stats['activity_logs']) }} {{ __('Total Activities') }}</span>
    </div>
    <div class="table-responsive text-nowrap">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>{{ __('User') }}</th>
                    <th>{{ __('Action / Description') }}</th>
                    <th>{{ __('Entity') }}</th>
                    <th class="text-end">{{ __('Date & Time') }}</th>
                </tr>
            </thead>
            <tbody class="table-border-bottom-0">
                @foreach($recentActivities as $log)
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-label-primary rounded-circle p-2">
                                    <i class="bx bx-user fs-6"></i>
                                </span>
                                <div>
                                    <span class="fw-semibold text-heading">{{ optional($log->causer)->name ?? __('System') }}</span>
                                    <small class="text-muted d-block">{{ optional($log->causer)->email ?? '' }}</small>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="badge bg-label-{{ $log->event == 'created' ? 'success' : ($log->event == 'deleted' ? 'danger' : 'info') }} me-1">
                                {{ __($log->event ? ucfirst($log->event) : 'Action') }}
                            </span>
                            <span class="text-heading">{{ $log->description ? __($log->description) : __('Performed action') }}</span>
                        </td>
                        <td>
                            <span class="badge bg-label-secondary font-monospace">
                                {{ __(class_basename($log->subject_type ?? 'Record')) }}
                                @if(!empty($log->subject_id)) #{{ $log->subject_id }} @endif
                            </span>
                        </td>
                        <td class="text-end text-muted small">
                            <i class="bx bx-time-five me-1 align-middle"></i>{{ optional($log->created_at)->diffForHumans() ?? '' }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<!-- ========================================================
     6. SYSTEM MODULE LAUNCHERS (QUICK ACCESS)
     ======================================================== -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-transparent py-3">
        <h5 class="mb-0 fw-bold text-heading">{{ __('System Modules') }}</h5>
    </div>
    <div class="card-body pt-0">
        <div class="row g-3">
            <!-- Academic -->
            <div class="col-12 col-sm-6 col-lg-4 col-xl-2">
                <a href="{{ route('academic.dashboard') }}" class="card border shadow-none p-3 text-decoration-none h-100 transition-all hover-elevate">
                    <div class="d-flex flex-column align-items-center text-center gap-2">
                        <span class="badge bg-label-primary rounded p-3">
                            <i class="bx bxs-graduation fs-2"></i>
                        </span>
                        <h6 class="mb-0 fw-bold text-heading">{{ __('Academic Management') }}</h6>
                        <small class="text-muted">{{ $stats['classes'] }} {{ __('Classes') }} • {{ $stats['stages'] }} {{ __('Stages') }}</small>
                    </div>
                </a>
            </div>

            <!-- Financial / Fees -->
            <div class="col-12 col-sm-6 col-lg-4 col-xl-2">
                <a href="{{ route('academic.fee-statistics.index') }}" class="card border shadow-none p-3 text-decoration-none h-100 transition-all hover-elevate">
                    <div class="d-flex flex-column align-items-center text-center gap-2">
                        <span class="badge bg-label-success rounded p-3">
                            <i class="bx bx-receipt fs-2"></i>
                        </span>
                        <h6 class="mb-0 fw-bold text-heading">{{ __('Fees & Collections') }}</h6>
                        <small class="text-muted">{{ number_format($stats['collected_fees'], 2) }} {{ __('Collected') }}</small>
                    </div>
                </a>
            </div>

            <!-- Accounting -->
            <div class="col-12 col-sm-6 col-lg-4 col-xl-2">
                @php $accRoute = Route::has('accounting.dashboard') ? route('accounting.dashboard') : (Route::has('accounting.index') ? route('accounting.index') : '#'); @endphp
                <a href="{{ $accRoute }}" class="card border shadow-none p-3 text-decoration-none h-100 transition-all hover-elevate">
                    <div class="d-flex flex-column align-items-center text-center gap-2">
                        <span class="badge bg-label-info rounded p-3">
                            <i class="bx bx-wallet fs-2"></i>
                        </span>
                        <h6 class="mb-0 fw-bold text-heading">{{ __('Accounting & Ledger') }}</h6>
                        <small class="text-muted">{{ $stats['accounts'] }} {{ __('Accounts') }} • {{ $stats['journals'] }} {{ __('Journals') }}</small>
                    </div>
                </a>
            </div>

            <!-- HR -->
            <div class="col-12 col-sm-6 col-lg-4 col-xl-2">
                @php $hrRoute = Route::has('hr.dashboard') ? route('hr.dashboard') : '#'; @endphp
                <a href="{{ $hrRoute }}" class="card border shadow-none p-3 text-decoration-none h-100 transition-all hover-elevate">
                    <div class="d-flex flex-column align-items-center text-center gap-2">
                        <span class="badge bg-label-danger rounded p-3">
                            <i class="bx bx-user-pin fs-2"></i>
                        </span>
                        <h6 class="mb-0 fw-bold text-heading">{{ __('Human Resources') }}</h6>
                        <small class="text-muted">{{ $stats['employees'] }} {{ __('Employees') }} • {{ $stats['departments'] }} {{ __('Depts') }}</small>
                    </div>
                </a>
            </div>

            <!-- Inventory -->
            <div class="col-12 col-sm-6 col-lg-4 col-xl-2">
                <a href="{{ route('inventory.dashboard') }}" class="card border shadow-none p-3 text-decoration-none h-100 transition-all hover-elevate">
                    <div class="d-flex flex-column align-items-center text-center gap-2">
                        <span class="badge bg-label-warning rounded p-3">
                            <i class="bx bx-store fs-2"></i>
                        </span>
                        <h6 class="mb-0 fw-bold text-heading">{{ __('Warehouses & Inventory') }}</h6>
                        <small class="text-muted">{{ $stats['warehouses'] }} {{ __('Warehouses') }}</small>
                    </div>
                </a>
            </div>

            <!-- Nurseries & Branches -->
            <div class="col-12 col-sm-6 col-lg-4 col-xl-2">
                <a href="{{ route('academic.academic-years.index') }}" class="card border shadow-none p-3 text-decoration-none h-100 transition-all hover-elevate">
                    <div class="d-flex flex-column align-items-center text-center gap-2">
                        <span class="badge bg-label-secondary rounded p-3">
                            <i class="bx bx-buildings fs-2"></i>
                        </span>
                        <h6 class="mb-0 fw-bold text-heading">{{ __('Nurseries & Branches') }}</h6>
                        <small class="text-muted">{{ $stats['branches'] }} {{ __('Branches') }}</small>
                    </div>
                </a>
            </div>
        </div>
    </div>
</div>
@endsection

@section('page-script')
<script>
(function () {
    const chartData = @json($chartData);

    function initAllDashboardCharts() {
        if (typeof window.ApexCharts === 'undefined') {
            setTimeout(initAllDashboardCharts, 60);
            return;
        }

        const primaryColor = (typeof window.erpGetChartPrimaryColor === 'function' ? window.erpGetChartPrimaryColor() : '') ||
            getComputedStyle(document.documentElement).getPropertyValue('--bs-primary').trim() || '#6366f1';
        const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';

        // 0A. Staff KPI Mini Peak-Highlighted Bar Sparkline (Image 1 & 2 style)
        const staffSparkEl = document.querySelector("#staffSparklineChart");
        if (staffSparkEl) {
            const rawStaffSpark = chartData.departments_chart?.series?.length ? chartData.departments_chart.series.slice(0, 8) : [3, 5, 4, 8, 6, 9, 5];
            const sparkColors = typeof window.erpPeakBarColors === 'function' ? window.erpPeakBarColors(rawStaffSpark, primaryColor) : [primaryColor];
            new ApexCharts(staffSparkEl, {
                chart: { type: 'bar', height: 54, sparkline: { enabled: true } },
                plotOptions: { bar: { distributed: true, borderRadius: 3, columnWidth: '58%' } },
                colors: sparkColors,
                series: [{ name: "{{ __('Employees') }}", data: rawStaffSpark }],
                tooltip: { y: { title: { formatter: () => '' } } }
            }).render();
        }

        // 0B. Chart of Accounts Mini Smooth Curve Sparkline (Image 2 style)
        const accSparkEl = document.querySelector("#accountsSparklineChart");
        if (accSparkEl) {
            const rawAccSpark = chartData.system_distribution_chart?.series?.length ? chartData.system_distribution_chart.series.slice(0, 7) : [4, 7, 5, 9, 6, 11, 8];
            new ApexCharts(accSparkEl, {
                chart: { type: 'area', height: 54, sparkline: { enabled: true } },
                stroke: { curve: 'smooth', width: 2.5, lineCap: 'round' },
                fill: {
                    type: 'gradient',
                    gradient: { shadeIntensity: 1, opacityFrom: 0.38, opacityTo: 0.02, stops: [0, 100] }
                },
                colors: ['#10b981'],
                series: [{ name: "{{ __('Records') }}", data: rawAccSpark }],
                tooltip: { y: { title: { formatter: () => '' } } }
            }).render();
        }

        // 1. Departments Interactive Spline Area Chart + Average Target Line (Image 2 & Vuexy style)
        const deptsEl = document.querySelector("#departmentsBarChart");
        if (deptsEl) {
            const deptsSeries = chartData.departments_chart?.series || [];
            const deptsLabels = chartData.departments_chart?.labels || [];
            const deptsAvg = deptsSeries.length ? Math.round((deptsSeries.reduce((a, b) => a + b, 0) / deptsSeries.length) * 10) / 10 : 0;

            const deptsOptions = {
                chart: {
                    type: 'area',
                    height: 390,
                    toolbar: { show: false },
                    fontFamily: 'inherit'
                },
                stroke: {
                    curve: 'smooth',
                    width: 3,
                    lineCap: 'round'
                },
                fill: {
                    type: 'gradient',
                    gradient: {
                        shadeIntensity: 1,
                        opacityFrom: 0.48,
                        opacityTo: 0.04,
                        stops: [0, 92, 100]
                    }
                },
                dataLabels: { enabled: false },
                colors: [primaryColor],
                series: [{
                    name: "{{ __('Staff & Employees') }}",
                    data: deptsSeries
                }],
                annotations: deptsAvg > 0 ? {
                    yaxis: [{
                        y: deptsAvg,
                        borderColor: '#f59e0b',
                        strokeDashArray: 5,
                        label: {
                            borderColor: '#f59e0b',
                            style: { color: '#fff', background: '#f59e0b', fontSize: '11px', fontWeight: 600, padding: { left: 8, right: 8, top: 2, bottom: 2 } },
                            text: "{{ __('Avg') }}: " + deptsAvg
                        }
                    }]
                } : {},
                grid: {
                    padding: { left: 28, right: 16, top: 8, bottom: 0 }
                },
                xaxis: {
                    categories: deptsLabels,
                    axisBorder: { show: false },
                    axisTicks: { show: false },
                    labels: {
                        rotate: -25,
                        trim: false,
                        style: { fontSize: '12px' }
                    }
                },
                yaxis: {
                    labels: {
                        formatter: val => Math.round(val),
                        style: { fontSize: '12px' }
                    }
                }
            };
            const deptsChart = new ApexCharts(deptsEl, deptsOptions);
            deptsChart.render();
            if (typeof window.erpAttachChartSwitcher === 'function') {
                window.erpAttachChartSwitcher(deptsChart, '#deptsChartSwitcher', primaryColor, deptsSeries);
            }
        }

        // 2. Classes by Academic Stage: Concentric Multi-Ring RadialBar + Donut Toggle (Image 1 style)
        const stagesEl = document.querySelector("#stagesDonutChart");
        if (stagesEl) {
            const stagesSeries = chartData.stages_chart?.series || [];
            const stagesLabels = chartData.stages_chart?.labels || [];
            const hasStagesData = stagesSeries.some(v => v > 0);
            const stageTotal = stagesSeries.reduce((a, b) => a + b, 0);
            const stageColors = [primaryColor, '#06b6d4', '#10b981', '#f59e0b', '#f43f5e', '#8b5cf6'];
            const radialSeries = hasStagesData ? stagesSeries.map(v => Math.max(8, Math.round((v / Math.max(1, stageTotal)) * 100))) : [0];

            let stagesChartInstance = null;

            function renderStagesChart(mode) {
                if (stagesChartInstance) {
                    stagesChartInstance.destroy();
                }
                if (mode === 'radialBar') {
                    stagesChartInstance = new ApexCharts(stagesEl, {
                        chart: { type: 'radialBar', height: 345, fontFamily: 'inherit' },
                        series: radialSeries,
                        labels: hasStagesData ? stagesLabels : ["{{ __('No data found') }}"],
                        colors: hasStagesData ? stageColors : ['#e2e8f0'],
                        plotOptions: {
                            radialBar: {
                                hollow: { size: '36%' },
                                track: {
                                    background: isDark ? 'rgba(255,255,255,0.06)' : 'rgba(15,23,42,0.05)',
                                    strokeWidth: '92%',
                                    margin: 6
                                },
                                dataLabels: {
                                    name: { fontSize: '12px', offsetY: -4 },
                                    value: {
                                        fontSize: '15px',
                                        fontWeight: 700,
                                        formatter: function (val, opts) {
                                            const idx = opts?.seriesIndex;
                                            if (typeof idx === 'number' && hasStagesData && typeof stagesSeries[idx] !== 'undefined') {
                                                return stagesSeries[idx] + ' (' + Math.round(val) + '%)';
                                            }
                                            return Math.round(val) + '%';
                                        }
                                    },
                                    total: {
                                        show: true,
                                        label: "{{ __('Classes') }}",
                                        formatter: () => String(stageTotal)
                                    }
                                }
                            }
                        },
                        stroke: { lineCap: 'round' },
                        legend: { show: true, position: 'bottom', fontSize: '12px', height: 84, itemMargin: { horizontal: 8, vertical: 5 } }
                    });
                } else {
                    stagesChartInstance = new ApexCharts(stagesEl, {
                        chart: { type: 'donut', height: 345, fontFamily: 'inherit' },
                        series: hasStagesData ? stagesSeries : [1],
                        labels: hasStagesData ? stagesLabels : ["{{ __('No data found') }}"],
                        colors: hasStagesData ? stageColors : ['#e2e8f0'],
                        plotOptions: {
                            pie: {
                                donut: {
                                    size: '70%',
                                    labels: {
                                        show: true,
                                        total: {
                                            show: true,
                                            label: "{{ __('Classes') }}",
                                            formatter: () => hasStagesData ? String(stageTotal) : '0'
                                        }
                                    }
                                }
                            }
                        },
                        dataLabels: { enabled: false },
                        legend: { position: 'bottom', fontSize: '12px', height: 84, itemMargin: { horizontal: 8, vertical: 5 } }
                    });
                }
                stagesChartInstance.render();
            }

            renderStagesChart('radialBar');
            const stageSwitcher = document.querySelector('#stagesChartSwitcher');
            if (stageSwitcher) {
                stageSwitcher.querySelectorAll('.erp-chart-tab').forEach(btn => {
                    btn.addEventListener('click', function () {
                        stageSwitcher.querySelectorAll('.erp-chart-tab').forEach(b => b.classList.remove('active'));
                        this.classList.add('active');
                        renderStagesChart(this.getAttribute('data-stage-type') || 'radialBar');
                    });
                });
            }
        }

        // 3. Fee Structure Highlighted Peak Bars + Target Line (Image 2 & 3 style)
        const feeTypesEl = document.querySelector("#feeTypesBarChart");
        if (feeTypesEl) {
            const feeSeries = chartData.fee_types_chart?.series || [];
            const feeLabels = chartData.fee_types_chart?.labels || [];
            const feePeakColors = typeof window.erpPeakBarColors === 'function' ? window.erpPeakBarColors(feeSeries, '#10b981') : ['#10b981'];
            const feeAvg = feeSeries.length ? Math.round((feeSeries.reduce((a, b) => a + b, 0) / feeSeries.length) * 10) / 10 : 0;

            const feeOptions = {
                chart: {
                    type: 'bar',
                    height: 270,
                    toolbar: { show: false },
                    fontFamily: 'inherit'
                },
                plotOptions: {
                    bar: {
                        distributed: feeSeries.length > 0,
                        borderRadius: 10,
                        borderRadiusApplication: 'end',
                        columnWidth: '48%'
                    }
                },
                dataLabels: { enabled: false },
                legend: { show: false },
                colors: feePeakColors,
                fill: { type: 'solid', opacity: 1 },
                series: [{
                    name: "{{ __('Defined Plans') }}",
                    data: feeSeries
                }],
                annotations: feeAvg > 0 ? {
                    yaxis: [{
                        y: feeAvg,
                        borderColor: '#0f172a',
                        strokeDashArray: 4,
                        label: {
                            borderColor: '#0f172a',
                            style: { color: '#fff', background: '#0f172a', fontSize: '11px', fontWeight: 600, padding: { left: 8, right: 8, top: 2, bottom: 2 } },
                            text: "{{ __('Target') }}: " + feeAvg
                        }
                    }]
                } : {},
                xaxis: {
                    categories: feeLabels,
                    axisBorder: { show: false },
                    axisTicks: { show: false },
                    labels: {
                        style: { fontSize: '12px' }
                    }
                },
                yaxis: {
                    labels: {
                        formatter: val => Math.round(val),
                        style: { fontSize: '12px' }
                    }
                }
            };
            const feeChart = new ApexCharts(feeTypesEl, feeOptions);
            feeChart.render();
            if (typeof window.erpAttachChartSwitcher === 'function') {
                window.erpAttachChartSwitcher(feeChart, '#feeChartSwitcher', '#10b981', feeSeries);
            }
        }

        // 4. System Record Distribution Donut Chart (paired with Ranked Progress Breakdown)
        const sysDistEl = document.querySelector("#systemDistributionDonutChart");
        if (sysDistEl) {
            const sysSeries = chartData.system_distribution_chart?.series || [];
            const sysLabels = chartData.system_distribution_chart?.labels || [];
            const hasSysData = sysSeries.some(v => v > 0);

            const sysOptions = {
                chart: {
                    type: 'donut',
                    height: 250,
                    fontFamily: 'inherit'
                },
                series: hasSysData ? sysSeries : [1],
                labels: hasSysData ? sysLabels : ["{{ __('No data found') }}"],
                colors: hasSysData ? ['#10b981', '#6366f1', '#06b6d4', '#f59e0b', '#14b8a6', '#8b5cf6'] : ['#e2e8f0'],
                plotOptions: {
                    pie: {
                        donut: {
                            size: '72%',
                            labels: {
                                show: true,
                                name: {
                                    show: true,
                                    fontSize: '12px',
                                    fontWeight: 600,
                                    offsetY: -4
                                },
                                value: {
                                    show: true,
                                    fontSize: '20px',
                                    fontWeight: 700,
                                    offsetY: 4,
                                    formatter: val => Number(val).toLocaleString()
                                },
                                total: {
                                    show: true,
                                    label: "{{ __('Records') }}",
                                    fontSize: '12px',
                                    fontWeight: 600,
                                    formatter: function (w) {
                                        if (!hasSysData) return '0';
                                        return w.globals.seriesTotals.reduce((a, b) => a + b, 0).toLocaleString();
                                    }
                                }
                            }
                        }
                    }
                },
                tooltip: {
                    fillSeriesColor: false,
                    y: {
                        formatter: val => Number(val).toLocaleString()
                    }
                },
                dataLabels: { enabled: false },
                legend: { show: false }
            };
            new ApexCharts(sysDistEl, sysOptions).render();
        }

        // 5. 3D Isometric Operations Matrix (Scroll-animated 3D cylinders + 2D Grid toggle with real non-zero data)
        if (typeof window.erpInitIso3DMatrix === 'function') {
            const isoItems = [];
            const seenLabels = new Set();
            const pushIso = (label, value, group) => {
                const num = Number(value) || 0;
                if (num > 0 && label && !seenLabels.has(label)) {
                    seenLabels.add(label);
                    isoItems.push({ label, value: num, group });
                }
            };

            (chartData.departments_chart?.labels || []).forEach((lbl, i) => {
                pushIso(lbl, chartData.departments_chart?.series?.[i], "{{ __('Departments') }}");
            });
            (chartData.stages_chart?.labels || []).forEach((lbl, i) => {
                pushIso(lbl, chartData.stages_chart?.series?.[i], "{{ __('Academic Stages') }}");
            });
            (chartData.fee_types_chart?.labels || []).forEach((lbl, i) => {
                pushIso(lbl, chartData.fee_types_chart?.series?.[i], "{{ __('Fees') }}");
            });
            (chartData.system_distribution_chart?.labels || []).forEach((lbl, i) => {
                pushIso(lbl, chartData.system_distribution_chart?.series?.[i], "{{ __('System Records') }}");
            });

            // Additional real operational stats from controller
            pushIso("{{ __('Students') }}", {{ (int) ($stats['students'] ?? 0) }}, "{{ __('Academic & Operations') }}");
            pushIso("{{ __('Attendances') }}", {{ (int) ($stats['attendances'] ?? 0) }}, "{{ __('Human Resources') }}");
            pushIso("{{ __('Journals') }}", {{ (int) ($stats['journals'] ?? 0) }}, "{{ __('Finance & Accounting') }}");
            pushIso("{{ __('Cash Accounts') }}", {{ (int) ($stats['cash_accounts'] ?? 0) }}, "{{ __('Finance & Accounting') }}");
            pushIso("{{ __('Subjects') }}", {{ (int) ($stats['subjects'] ?? 0) }}, "{{ __('Academic & Operations') }}");
            pushIso("{{ __('Lessons') }}", {{ (int) ($stats['lessons'] ?? 0) }}, "{{ __('Academic & Operations') }}");
            pushIso("{{ __('Audit Logs') }}", {{ (int) ($stats['activity_logs'] ?? 0) }}, "{{ __('System Records') }}");
            pushIso("{{ __('Warehouses') }}", {{ (int) ($stats['warehouses'] ?? 0) }}, "{{ __('Inventory & Logistics') }}");
            pushIso("{{ __('Branches') }}", {{ (int) ($stats['branches'] ?? 0) }}, "{{ __('System Records') }}");

            window.erpInitIso3DMatrix({
                canvasSelector: '#isoOperationsCanvas',
                tooltipSelector: '#isoOperationsTooltip',
                gridSelector: '#isoOperationsGrid',
                switcherSelector: '#isoMatrixSwitcher',
                items: isoItems
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAllDashboardCharts);
    } else {
        initAllDashboardCharts();
    }
})();
</script>
@endsection
