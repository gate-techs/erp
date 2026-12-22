@extends('layouts/contentNavbarLayout')

@section('title', __('Accounting Dashboard') . ' - ' . config('variables.templateName'))

@section('vendor-style')
@vite('resources/assets/vendor/libs/apex-charts/apex-charts.scss')
<style>
    .acc-dash {
        --acc-accent: var(--bs-primary, #0b284e);
        --acc-negative: #a4453f;
        --acc-muted: #64748b;
        --acc-line: rgba(15, 23, 42, 0.09);
        --acc-soft: rgba(15, 23, 42, 0.035);
    }
    [data-bs-theme="dark"] .acc-dash {
        --acc-accent: var(--erp-dark-accent, #93c5fd);
        --acc-negative: #e09089;
        --acc-muted: #94a3b8;
        --acc-line: rgba(255, 255, 255, 0.08);
        --acc-soft: rgba(255, 255, 255, 0.035);
    }

    /* Flat surfaces: thin border, no gradients, no lift, no glow */
    .content-wrapper .acc-dash .card {
        border: 1px solid var(--acc-line) !important;
        border-radius: 0.625rem !important;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04) !important;
        transform: none !important;
        animation: none !important;
    }
    .acc-dash .card-header { border-color: var(--acc-line) !important; }

    /* One calm entrance for the whole page, section by section */
    .content-wrapper .acc-dash .acc-reveal,
    .content-wrapper .acc-dash .card.acc-reveal {
        animation: accReveal 0.45s cubic-bezier(0.22, 1, 0.36, 1) both !important;
        animation-delay: calc(var(--acc-step, 0) * 60ms) !important;
    }
    @keyframes accReveal {
        from { opacity: 0; transform: translateY(8px); }
        to { opacity: 1; transform: none; }
    }

    /* KPI strip: one card, four columns separated by hairlines */
    .content-wrapper .acc-dash .acc-kpis {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 1px;
        background: var(--acc-line);
        overflow: hidden;
    }
    .acc-kpi { background: var(--bs-paper-bg, #fff); padding: 1.25rem 1.5rem; min-width: 0; }
    .acc-kpi-label {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        color: var(--acc-muted);
        font-size: 0.8125rem;
        font-weight: 600;
        margin-bottom: 0.75rem;
    }
    .acc-kpi-label i { font-size: 1.15rem; opacity: 0.6; }
    .acc-kpi-value {
        font-size: 1.5rem;
        line-height: 1.25;
        margin-bottom: 0.25rem;
        color: var(--bs-heading-color);
        overflow-wrap: anywhere;
    }
    .acc-kpi-meta { color: var(--acc-muted); font-size: 0.75rem; }
    @media (max-width: 1199.98px) { .content-wrapper .acc-dash .acc-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 575.98px) { .content-wrapper .acc-dash .acc-kpis { grid-template-columns: minmax(0, 1fr); } }

    .acc-dash .financial-num {
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }
    .acc-dash .acc-negative { color: var(--acc-negative) !important; }
    .acc-dash .acc-link { color: var(--acc-accent) !important; }

    .acc-tag {
        display: inline-block;
        padding: 0.15rem 0.55rem;
        border: 1px solid var(--acc-line);
        border-radius: 0.375rem;
        background: var(--acc-soft);
        color: var(--acc-muted);
        font-size: 0.6875rem;
        font-weight: 600;
    }

    .acc-dash thead th {
        background: var(--bs-paper-bg, #fff) !important;
        color: var(--acc-muted) !important;
        font-size: 0.75rem;
        border-bottom: 1px solid var(--acc-line) !important;
    }
    .acc-dash tbody td { border-color: var(--acc-line) !important; }

    @media (prefers-reduced-motion: reduce) {
        .content-wrapper .acc-dash .acc-reveal,
        .content-wrapper .acc-dash .card.acc-reveal { animation: none !important; }
    }
</style>
@endsection

@section('vendor-script')
@vite('resources/assets/vendor/libs/apex-charts/apexcharts.js')
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
@endsection

@section('content')
<div class="acc-dash">
<!-- Standard ERP Header -->
<div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 acc-reveal">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-calculator acc-link font-24"></i>
            <span>{{ __('Accounting Dashboard') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Dashboard') }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex align-items-center flex-wrap gap-2">
        <form action="{{ route('accounting.dashboard') }}" method="GET" class="d-inline-block">
            <select name="entity_id" id="dashboard_entity_id" class="form-select select2" data-control="select2" onchange="this.form.submit()" style="min-width: 220px;">
                <option value="">{{ __('All Accounting Entities') }}</option>
                @foreach($entities as $ent)
                    <option value="{{ $ent->id }}" @selected($selectedEntityId == $ent->id)>
                        {{ $ent->translate(app()->getLocale())?->name ?? $ent->translate('ar')?->name ?? $ent->code }} ({{ $ent->code }})
                    </option>
                @endforeach
            </select>
        </form>

        <a href="{{ route('accounting.ai-assistant.index') }}" class="btn btn-label-secondary d-flex align-items-center gap-1 text-nowrap">
            <i class="icon-base bx bx-bot font-18"></i>
            <span>{{ __('Smart Assistant') }}</span>
        </a>

        <a href="{{ route('accounting.guide') }}" class="btn btn-label-secondary d-flex align-items-center gap-1 text-nowrap">
            <i class="icon-base bx bx-book-open font-18"></i>
            <span>{{ __('System Guide') }}</span>
        </a>

        <a href="{{ route('accounting.journal-entries.create') }}" class="btn btn-primary d-flex align-items-center gap-2 shadow-sm text-nowrap">
            <i class="icon-base bx bx-plus font-18"></i>
            <span>{{ __('New Entry') }}</span>
        </a>
    </div>
</div>

<!-- 1. KPI Strip -->
<div class="card mb-4 acc-kpis acc-reveal" style="--acc-step: 1">
    <div class="acc-kpi">
        <div class="acc-kpi-label">
            <span>{{ __('Total Revenues') }}</span>
            <i class="icon-base bx bx-trending-up"></i>
        </div>
        <div class="acc-kpi-value financial-num" data-count="{{ round($kpis['revenue'], 3) }}">{{ number_format($kpis['revenue'], 3) }}</div>
        <div class="acc-kpi-meta">{{ $currencySymbol }} &bull; {{ __('Income Accounts') }}</div>
    </div>
    <div class="acc-kpi">
        <div class="acc-kpi-label">
            <span>{{ __('Total Expenses') }}</span>
            <i class="icon-base bx bx-trending-down"></i>
        </div>
        <div class="acc-kpi-value financial-num" data-count="{{ round($kpis['expenses'], 3) }}">{{ number_format($kpis['expenses'], 3) }}</div>
        <div class="acc-kpi-meta">{{ $currencySymbol }} &bull; {{ __('Operating Expenses') }}</div>
    </div>
    <div class="acc-kpi">
        <div class="acc-kpi-label">
            <span>{{ __('Net Profit / (Loss)') }}</span>
            <i class="icon-base bx bx-coin-stack"></i>
        </div>
        <div class="acc-kpi-value financial-num{{ $kpis['net_profit'] < 0 ? ' acc-negative' : '' }}" data-count="{{ round($kpis['net_profit'], 3) }}">{{ number_format($kpis['net_profit'], 3) }}</div>
        <div class="acc-kpi-meta">{{ $currencySymbol }} &bull; {{ __('Net Operations') }} &bull; <span class="financial-num">{{ $kpis['profit_margin'] }}%</span></div>
    </div>
    <div class="acc-kpi">
        <div class="acc-kpi-label">
            <span>{{ __('Cash & Bank Liquidity') }}</span>
            <i class="icon-base bx bx-wallet"></i>
        </div>
        <div class="acc-kpi-value financial-num" data-count="{{ round($kpis['total_liquidity'], 3) }}">{{ number_format($kpis['total_liquidity'], 3) }}</div>
        <div class="acc-kpi-meta">{{ $currencySymbol }} &bull; {{ __('Total Available Cash') }}</div>
    </div>
</div>

<!-- 2. Chart 1: Revenue vs Expense Trend (Full Width بالعرض كامل) -->
<div class="row g-4 mb-4 acc-reveal" style="--acc-step: 2">
    <div class="col-12">
        <div class="card">
            <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="fw-bold mb-0 text-heading">{{ __('Revenue vs Expense Trend (Last 6 Months)') }}</h6>
                    <small class="text-muted">{{ __('Monthly comparison of realized revenue against recorded expenses') }}</small>
                </div>
                <span class="acc-tag">{{ $currencySymbol }}</span>
            </div>
            <div class="card-body pt-3">
                <div id="revenueExpenseChart" style="min-height: 320px;"></div>
            </div>
        </div>
    </div>
</div>

<!-- 3. Additional Analytics Charts Row (3 Charts Underneath) -->
<div class="row g-4 mb-4 acc-reveal" style="--acc-step: 3">
    <!-- Chart 2: Expense Breakdown -->
    <div class="col-12 col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-transparent border-bottom py-3">
                <h6 class="fw-bold mb-0 text-heading">{{ __('Expense Breakdown') }}</h6>
                <small class="text-muted">{{ __('Breakdown of top expense accounts') }}</small>
            </div>
            <div class="card-body pt-3 d-flex flex-column justify-content-center">
                <div id="expenseBreakdownChart" style="min-height: 290px;"></div>
            </div>
        </div>
    </div>

    <!-- Chart 3: Treasury Liquidity Breakdown -->
    <div class="col-12 col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-transparent border-bottom py-3">
                <h6 class="fw-bold mb-0 text-heading">{{ __('Cash Liquidity Distribution') }}</h6>
                <small class="text-muted">{{ __('Proportion of available balances in cash vaults and bank accounts') }}</small>
            </div>
            <div class="card-body pt-3 d-flex flex-column justify-content-center">
                <div id="liquidityDistributionChart" style="min-height: 290px;"></div>
            </div>
        </div>
    </div>

    <!-- Chart 4: Journal Operations Breakdown -->
    <div class="col-12 col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-transparent border-bottom py-3">
                <h6 class="fw-bold mb-0 text-heading">{{ __('Operations Volume by Journal') }}</h6>
                <small class="text-muted">{{ __('Number of posted entries per journal') }}</small>
            </div>
            <div class="card-body pt-3 d-flex flex-column justify-content-center">
                <div id="journalActivityChart" style="min-height: 290px;"></div>
            </div>
        </div>
    </div>
</div>

<!-- 4. Chart 5: Cash Inflow vs Outflow Trend (Full Width) -->
<div class="row g-4 mb-4 acc-reveal" style="--acc-step: 4">
    <div class="col-12">
        <div class="card">
            <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="fw-bold mb-0 text-heading">{{ __('Cash Inflows & Outflows (Monthly Cash Flow)') }}</h6>
                    <small class="text-muted">{{ __('Total inflows and outflows from bank accounts and cash vaults') }}</small>
                </div>
                <span class="acc-tag">{{ $currencySymbol }}</span>
            </div>
            <div class="card-body pt-3">
                <div id="cashFlowChart" style="min-height: 290px;"></div>
            </div>
        </div>
    </div>
</div>

<!-- 5. Operational Tables (Stacked cleanly) -->
<!-- Table 1: Cash & Bank Accounts (Full Width) -->
<div class="card mb-4 acc-reveal" style="--acc-step: 5">
    <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between gap-3">
        <div style="min-width: 0;">
            <h6 class="fw-bold mb-0 text-heading">{{ __('Cash & Bank Account Balances') }}</h6>
            <small class="text-muted">{{ __('General Ledger recorded balances for cash accounts') }}</small>
        </div>
        <a href="{{ route('accounting.cash-accounts.index') }}" class="btn btn-sm btn-label-secondary text-nowrap flex-shrink-0">{{ __('View All') }}</a>
    </div>
    <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
        <table class="table table-hover align-middle mb-0 text-nowrap">
            <thead class="sticky-top">
                <tr>
                    <th style="width: 140px;">{{ __('Account Code') }}</th>
                    <th>{{ __('Account Name') }}</th>
                    <th>{{ __('Bank / Branch') }}</th>
                    <th class="text-center" style="width: 120px;">{{ __('Type') }}</th>
                    <th class="text-end" style="width: 180px;">{{ __('Book Balance') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($cashAccounts as $ca)
                    <tr>
                        <td><span class="fw-bold font-monospace acc-link font-12">{{ $ca['code'] }}</span></td>
                        <td><span class="fw-semibold text-heading">{{ $ca['name'] }}</span></td>
                        <td><span class="text-muted">{{ $ca['bank_name'] ?: '-' }}</span></td>
                        <td class="text-center">
                            @if($ca['type'] === 'bank')
                                <span class="acc-tag">{{ __('Bank') }}</span>
                            @else
                                <span class="acc-tag">{{ __('Cash Safe') }}</span>
                            @endif
                        </td>
                        <td class="text-end fw-bold financial-num {{ $ca['balance'] >= 0 ? 'text-heading' : 'acc-negative' }}">
                            {{ number_format($ca['balance'], 3) }} {{ $currencySymbol }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center py-4 text-muted">{{ __('No accounts recorded.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Table 2: Recent Journal Entries (Full Width) -->
<div class="card mb-4 acc-reveal" style="--acc-step: 6">
    <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between gap-3">
        <div style="min-width: 0;">
            <h6 class="fw-bold mb-0 text-heading">{{ __('Recent Journal Entries') }}</h6>
            <small class="text-muted">{{ __('Latest transactions and daily entries recorded in the system') }}</small>
        </div>
        <a href="{{ route('accounting.journal-entries.index') }}" class="btn btn-sm btn-label-secondary text-nowrap flex-shrink-0">{{ __('View All') }}</a>
    </div>
    <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
        <table class="table table-hover align-middle mb-0 text-nowrap">
            <thead class="sticky-top">
                <tr>
                    <th style="width: 160px;">{{ __('Entry #') }}</th>
                    <th style="width: 180px;">{{ __('Journal') }}</th>
                    <th style="width: 120px;">{{ __('Date') }}</th>
                    <th>{{ __('Description / Narration') }}</th>
                    <th class="text-end" style="width: 160px;">{{ __('Total Amount') }}</th>
                    <th class="text-center" style="width: 120px;">{{ __('Status') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentEntries as $entry)
                    <tr>
                        <td>
                            <a href="{{ route('accounting.journal-entries.show', $entry->id) }}" class="fw-bold acc-link font-monospace">
                                {{ $entry->entry_number }}
                            </a>
                        </td>
                        <td>
                            <span class="acc-tag">
                                {{ $entry->journal?->translate(app()->getLocale())?->name ?? $entry->journal?->code }}
                            </span>
                        </td>
                        <td><span class="font-monospace text-heading font-12">{{ $entry->entry_date->format('Y-m-d') }}</span></td>
                        <td><span class="text-truncate d-inline-block font-12" style="max-width: 320px;">{{ $entry->narration ?: '-' }}</span></td>
                        <td class="text-end fw-bold text-heading financial-num">{{ number_format($entry->total_debit, 3) }} {{ $currencySymbol }}</td>
                        <td class="text-center">
                            <span class="badge {{ $entry->status->badgeClass() }} font-11">{{ $entry->status->label() }}</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">{{ __('No recent journal entries recorded.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
</div>
@include("accounting::partials.data-overview")
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const isRtl = $('html').attr('dir') === 'rtl' || $('html').attr('lang') === 'ar';
    const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // One brand colour plus neutral slates; no rainbow series
    const rootStyle = getComputedStyle(document.documentElement);
    const accent = isDark ? '#93b4e0' : (rootStyle.getPropertyValue('--bs-primary').trim() || '#0b284e');
    const slate = isDark ? '#64748b' : '#a8b4c4';
    const ramp = isDark
        ? ['#93b4e0', '#7693bd', '#5d769b', '#94a3b8', '#64748b', '#475569']
        : [accent, '#3d5a80', '#6b84a6', '#94a3b8', '#b8c3d1', '#d5dce6'];
    const surface = isDark ? (rootStyle.getPropertyValue('--bs-paper-bg').trim() || '#2b2c40') : '#ffffff';
    const animations = {
        enabled: !reduceMotion,
        easing: 'easeout',
        speed: 700,
        animateGradually: { enabled: false },
        dynamicAnimation: { enabled: !reduceMotion, speed: 350 }
    };
    const noShadow = { enabled: false };

    // Count the KPI figures up once, ending on the server-formatted text
    if (!reduceMotion) {
        const format = new Intl.NumberFormat('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
        document.querySelectorAll('.acc-dash [data-count]').forEach(el => {
            const target = parseFloat(el.dataset.count);
            const finalText = el.textContent;
            if (!target) return;
            let start = null;
            const tick = now => {
                start = start ?? now;
                const p = Math.min((now - start) / 800, 1);
                el.textContent = p < 1 ? format.format(target * (1 - Math.pow(1 - p, 3))) : finalText;
                if (p < 1) requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
        });
    }

    // 1. Revenue & Expense Trend Chart (Full Width)
    const trendLabels = @json($trend['labels']);
    const revenueData = @json($trend['revenues']);
    const expenseData = @json($trend['expenses']);

    const trendChartEl = document.querySelector('#revenueExpenseChart');
    if (trendChartEl) {
        const trendOptions = {
            chart: {
                height: 320,
                type: 'area',
                toolbar: { show: false },
                fontFamily: 'inherit',
                animations: animations,
                dropShadow: noShadow
            },
            dataLabels: { enabled: false },
            stroke: {
                curve: 'smooth',
                width: [2.5, 2],
                dashArray: [0, 5]
            },
            series: [
                {
                    name: '{{ __("Revenues") }}',
                    data: revenueData
                },
                {
                    name: '{{ __("Expenses") }}',
                    data: expenseData
                }
            ],
            colors: [accent, slate],
            fill: {
                type: 'gradient',
                gradient: {
                    shadeIntensity: 1,
                    opacityFrom: 0.14,
                    opacityTo: 0.01,
                    stops: [0, 95, 100]
                }
            },
            xaxis: {
                categories: trendLabels,
                labels: {
                    style: { colors: '#64748b', fontSize: '12px' }
                },
                axisBorder: { show: false },
                axisTicks: { show: false }
            },
            yaxis: {
                labels: {
                    formatter: val => val.toLocaleString(),
                    style: { colors: '#64748b', fontSize: '12px' }
                }
            },
            grid: {
                borderColor: isDark ? 'rgba(255,255,255,0.08)' : '#e9edf3',
                strokeDashArray: 4
            },
            tooltip: {
                y: {
                    formatter: val => val.toLocaleString() + ' {{ $currencySymbol }}'
                }
            },
            legend: {
                position: 'top',
                horizontalAlign: isRtl ? 'right' : 'left',
                labels: { colors: '#64748b' }
            }
        };

        const trendChart = new ApexCharts(trendChartEl, trendOptions);
        trendChart.render();
    }

    // 2. Expense Breakdown Donut Chart
    const expenseLabels = @json($expenseBreakdown['labels']);
    const expenseSeries = @json($expenseBreakdown['series']);

    const expenseChartEl = document.querySelector('#expenseBreakdownChart');
    if (expenseChartEl) {
        if (expenseSeries.length === 0 || expenseSeries.every(v => v === 0)) {
            expenseChartEl.innerHTML = '<div class="text-center py-5 text-muted"><i class="icon-base bx bx-pie-chart text-muted font-32 mb-2 d-block"></i><span>{{ __("No expenses recorded for this period.") }}</span></div>';
        } else {
            const expenseOptions = {
                chart: {
                    height: 290,
                    type: 'donut',
                    fontFamily: 'inherit',
                    animations: animations,
                    dropShadow: noShadow
                },
                series: expenseSeries,
                labels: expenseLabels,
                colors: ramp,
                stroke: { width: 2, colors: [surface] },
                dataLabels: { enabled: false },
                legend: {
                    position: 'bottom',
                    labels: { colors: '#64748b' }
                },
                tooltip: {
                    y: {
                        formatter: val => val.toLocaleString() + ' {{ $currencySymbol }}'
                    }
                },
                plotOptions: {
                    pie: {
                        donut: {
                            size: '76%',
                            labels: {
                                show: true,
                                value: {
                                    fontSize: '18px',
                                    fontWeight: 700,
                                    formatter: val => parseFloat(val).toLocaleString()
                                },
                                total: {
                                    show: true,
                                    label: '{{ __("Total") }}',
                                    fontSize: '13px',
                                    formatter: w => {
                                        const sum = w.globals.seriesTotals.reduce((a, b) => a + b, 0);
                                        return sum.toLocaleString();
                                    }
                                }
                            }
                        }
                    }
                }
            };

            const expenseChart = new ApexCharts(expenseChartEl, expenseOptions);
            expenseChart.render();
        }
    }

    // 3. Liquidity Distribution Donut Chart
    const liqLabels = @json($liquidityDistribution['labels']);
    const liqSeries = @json($liquidityDistribution['series']);

    const liqChartEl = document.querySelector('#liquidityDistributionChart');
    if (liqChartEl) {
        if (liqSeries.length === 0 || liqSeries.every(v => v === 0)) {
            liqChartEl.innerHTML = '<div class="text-center py-5 text-muted"><i class="icon-base bx bx-wallet text-muted font-32 mb-2 d-block"></i><span>{{ __("No balances currently available.") }}</span></div>';
        } else {
            const liqOptions = {
                chart: {
                    height: 290,
                    type: 'donut',
                    fontFamily: 'inherit',
                    animations: animations,
                    dropShadow: noShadow
                },
                series: liqSeries,
                labels: liqLabels,
                colors: ramp,
                stroke: { width: 2, colors: [surface] },
                dataLabels: { enabled: false },
                legend: {
                    position: 'bottom',
                    labels: { colors: '#64748b' }
                },
                tooltip: {
                    y: {
                        formatter: val => val.toLocaleString() + ' {{ $currencySymbol }}'
                    }
                },
                plotOptions: {
                    pie: {
                        donut: {
                            size: '76%',
                            labels: {
                                show: true,
                                value: {
                                    fontSize: '18px',
                                    fontWeight: 700,
                                    formatter: val => parseFloat(val).toLocaleString()
                                },
                                total: {
                                    show: true,
                                    label: '{{ __("Total Liquidity") }}',
                                    fontSize: '12px',
                                    formatter: w => {
                                        const sum = w.globals.seriesTotals.reduce((a, b) => a + b, 0);
                                        return sum.toLocaleString();
                                    }
                                }
                            }
                        }
                    }
                }
            };

            const liqChart = new ApexCharts(liqChartEl, liqOptions);
            liqChart.render();
        }
    }

    // 4. Journal Operations Volume Bar Chart
    const journalLabels = @json($journalActivity['labels']);
    const journalSeries = @json($journalActivity['series']);

    const journalChartEl = document.querySelector('#journalActivityChart');
    if (journalChartEl) {
        if (journalSeries.length === 0) {
            journalChartEl.innerHTML = '<div class="text-center py-5 text-muted"><i class="icon-base bx bx-book-open text-muted font-32 mb-2 d-block"></i><span>{{ __("No operations recorded in journals.") }}</span></div>';
        } else {
            const journalOptions = {
                chart: {
                    height: 290,
                    type: 'bar',
                    toolbar: { show: false },
                    fontFamily: 'inherit',
                    animations: animations,
                    dropShadow: noShadow
                },
                plotOptions: {
                    bar: {
                        borderRadius: 3,
                        columnWidth: '38%'
                    }
                },
                dataLabels: { enabled: false },
                series: [{
                    name: '{{ __("Number of Entries") }}',
                    data: journalSeries
                }],
                colors: [accent],
                fill: { type: 'solid', opacity: 1 },
                xaxis: {
                    categories: journalLabels,
                    labels: {
                        style: { colors: '#64748b', fontSize: '11px' }
                    },
                    axisBorder: { show: false },
                    axisTicks: { show: false }
                },
                yaxis: {
                    labels: {
                        formatter: val => Math.round(val),
                        style: { colors: '#64748b', fontSize: '11px' }
                    }
                },
                grid: {
                    borderColor: isDark ? 'rgba(255,255,255,0.08)' : '#e9edf3',
                    strokeDashArray: 4
                },
                legend: { show: false }
            };

            const journalChart = new ApexCharts(journalChartEl, journalOptions);
            journalChart.render();
        }
    }

    // 5. Cash Flow Inflow vs Outflow Trend Chart
    const cfLabels = @json($cashFlowTrend['labels']);
    const cfInflows = @json($cashFlowTrend['inflows']);
    const cfOutflows = @json($cashFlowTrend['outflows']);

    const cfChartEl = document.querySelector('#cashFlowChart');
    if (cfChartEl) {
        const cfOptions = {
            chart: {
                height: 290,
                type: 'bar',
                toolbar: { show: false },
                fontFamily: 'inherit',
                animations: animations,
                dropShadow: noShadow
            },
            plotOptions: {
                bar: {
                    borderRadius: 3,
                    columnWidth: '38%'
                }
            },
            dataLabels: { enabled: false },
            series: [
                {
                    name: '{{ __("Cash & Bank Inflows (In)") }}',
                    data: cfInflows
                },
                {
                    name: '{{ __("Cash & Bank Outflows (Out)") }}',
                    data: cfOutflows
                }
            ],
            colors: [accent, slate],
            fill: { type: 'solid', opacity: 1 },
            xaxis: {
                categories: cfLabels,
                labels: {
                    style: { colors: '#64748b', fontSize: '12px' }
                },
                axisBorder: { show: false },
                axisTicks: { show: false }
            },
            yaxis: {
                labels: {
                    formatter: val => val.toLocaleString(),
                    style: { colors: '#64748b', fontSize: '11px' }
                }
            },
            grid: {
                borderColor: isDark ? 'rgba(255,255,255,0.08)' : '#e9edf3',
                strokeDashArray: 4
            },
            tooltip: {
                y: {
                    formatter: val => val.toLocaleString() + ' {{ $currencySymbol }}'
                }
            },
            legend: {
                position: 'top',
                horizontalAlign: isRtl ? 'right' : 'left',
                labels: { colors: '#64748b' }
            }
        };

        const cfChart = new ApexCharts(cfChartEl, cfOptions);
        cfChart.render();
    }
});
</script>
@endsection
