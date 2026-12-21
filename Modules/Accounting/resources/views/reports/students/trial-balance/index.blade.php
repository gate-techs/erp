@extends('layouts/contentNavbarLayout')

@section('title', __('ميزان الطلاب') . ' - ' . config('variables.templateName'))

@section('page-style')
<style>
#studentsTrialBalanceTable {
    font-size: 12.5px;
}
#studentsTrialBalanceTable th {
    padding: 0.5rem 0.65rem;
    font-size: 12px;
    white-space: nowrap;
    vertical-align: middle;
}
#studentsTrialBalanceTable td {
    padding: 0.45rem 0.65rem;
    vertical-align: middle;
}
.student-link:hover {
    text-decoration: underline !important;
}
</style>
@endsection

@section('content')
<!-- Header Toolbar -->
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('ميزان الطلاب') }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('ميزان الطلاب') }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex align-items-center gap-2">
        @can('accounting.reports.export')
        <a href="{{ route('accounting.reports.students-trial-balance.export', request()->all()) }}" class="btn btn-label-success">
            <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
        </a>
        @endcan

        @can('accounting.reports.print')
        <div class="btn-group">
            <a href="{{ route('accounting.reports.students-trial-balance.print', array_merge(request()->all(), ['orientation' => 'landscape'])) }}" target="_blank" class="btn btn-primary">
                <i class="bx bx-printer me-1"></i> {{ __('Print Report') }}
            </a>
            <button type="button" class="btn btn-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="visually-hidden">{{ __('Template Options') }}</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow">
                <li><h6 class="dropdown-header text-uppercase small">{{ __('Choose Print Template:') }}</h6></li>
                @forelse($printTemplates as $tpl)
                    <li>
                        <a class="dropdown-item d-flex align-items-center justify-content-between py-2" target="_blank"
                           href="{{ route('accounting.reports.students-trial-balance.print', array_merge(request()->all(), ['template_id' => $tpl->id, 'orientation' => 'landscape'])) }}">
                            <span>
                                <i class="bx bx-file me-2 text-primary"></i> {{ $tpl->display_name ?? $tpl->name }}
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

<!-- Filters Toolbar (Exact Trial Balance Style) -->
<div class="card shadow-sm border-0 mb-4" id="filtersCard">
    <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <h6 class="fw-bold mb-0 text-heading">{{ __('فلترة ميزان الطلاب') }}</h6>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="btn-group btn-group-sm" role="group" id="quickDateFilters" aria-label="{{ __('Time Periods') }}">
                <button type="button" class="btn btn-outline-secondary" data-range="all">{{ __('All') }}</button>
                <button type="button" class="btn btn-outline-secondary" data-range="today">{{ __('Today') }}</button>
                <button type="button" class="btn btn-outline-secondary" data-range="month">{{ __('This Month') }}</button>
                <button type="button" class="btn btn-outline-secondary" data-range="quarter">{{ __('This Quarter') }}</button>
                <button type="button" class="btn btn-outline-secondary" data-range="year">{{ __('This Year') }}</button>
            </div>

            <button type="button" id="btnResetFilters" class="btn btn-label-secondary btn-sm shadow-xs">
                <span>{{ __('Reset') }}</span>
            </button>
        </div>
    </div>

    <form method="GET" action="{{ route('accounting.reports.students-trial-balance') }}" id="filterForm">
        <div class="card-body pt-3 pb-3">
            <div class="row g-3">
                @if(!empty($branches))
                <div class="col-12 col-md-4">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_branch_id">
                        {{ __('Branch') }}
                    </label>
                    <select id="filter_branch_id" name="branch_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('All Branches') }}" data-allow-clear="true">
                        <option value="">{{ __('All Branches') }}</option>
                        @foreach($branches as $b)
                            <option value="{{ $b['id'] }}" @selected((string) request('branch_id') === (string) $b['id'])>
                                {{ $b['name'] }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @endif

                @if(!empty($nurseries))
                <div class="col-12 col-md-4">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_nursery_id">
                        {{ __('Nursery') }}
                    </label>
                    <select id="filter_nursery_id" name="nursery_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('All Nurseries') }}" data-allow-clear="true">
                        <option value="">{{ __('All Nurseries') }}</option>
                        @foreach($nurseries as $n)
                            <option value="{{ $n['id'] }}" @selected((string) request('nursery_id') === (string) $n['id'])>
                                {{ $n['name'] }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @endif

                <div class="col-12 col-md-4">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_source">
                        {{ __('مصدر البيانات') }}
                    </label>
                    <select id="filter_source" name="source" class="form-select">
                        <option value="gl" @selected(($filters['source'] ?? 'gl') === 'gl')>{{ __('قيود الأستاذ العام (1113111001 — مطابق 100%)') }}</option>
                        <option value="fees" @selected(($filters['source'] ?? 'gl') === 'fees')>{{ __('رسوم الطلاب (بالأسماء — fee_payments)') }}</option>
                    </select>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_balance_filter">
                        {{ __('نطاق العرض') }}
                    </label>
                    <select id="filter_balance_filter" name="balance_filter" class="form-select">
                        <option value="active" @selected($filters['balance_filter'] === 'active')>{{ __('الطلاب ذوي الأرصدة أو الحركة فقط') }}</option>
                        <option value="with_balance" @selected($filters['balance_filter'] === 'with_balance')>{{ __('الطلاب ذوي الأرصدة المتبقية فقط') }}</option>
                        <option value="all" @selected($filters['balance_filter'] === 'all')>{{ __('جميع الطلاب (بما فيهم الصفري)') }}</option>
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_from_date">
                        {{ __('From Date') }}
                    </label>
                    <input type="date" name="from_date" id="filter_from_date" class="form-control" value="{{ $filters['from_date'] }}">
                </div>

                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_to_date">
                        {{ __('To Date') }}
                    </label>
                    <input type="date" name="to_date" id="filter_to_date" class="form-control" value="{{ $filters['to_date'] }}">
                </div>
            </div>
        </div>
    </form>
</div>

<!-- Responsive Odoo-Style Students Trial Balance Table -->
<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="studentsTrialBalanceTable">
            <thead>
                <tr class="table-light text-muted border-bottom text-center">
                    <th rowspan="2" class="text-start" style="min-width: 340px;">{{ __('Student') }}</th>
                    <th colspan="2" class="border-start border-end py-1">{{ __('Opening Balance') }}</th>
                    <th colspan="2" class="border-end py-1">{{ __('Period Movements') }}</th>
                    <th colspan="2" class="py-1">{{ __('Ending Balance') }}</th>
                </tr>
                <tr class="table-light text-muted border-bottom text-center">
                    <th style="width: 110px;" class="border-start text-end py-1">{{ __('Debit') }}</th>
                    <th style="width: 110px;" class="border-end text-end py-1">{{ __('Credit') }}</th>
                    <th style="width: 110px;" class="text-end py-1">{{ __('Debit') }}</th>
                    <th style="width: 110px;" class="border-end text-end py-1">{{ __('Credit') }}</th>
                    <th style="width: 110px;" class="text-end py-1">{{ __('Debit') }}</th>
                    <th style="width: 110px;" class="text-end py-1">{{ __('Credit') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    @php
                        $detailUrl = route('accounting.reports.students-balances', [
                            'student_id' => $row['student_id'],
                            'branch_id'  => $filters['branch_id'],
                            'nursery_id' => $filters['nursery_id'],
                            'from_date'  => $filters['from_date'],
                            'to_date'    => $filters['to_date'],
                        ]);
                    @endphp
                    <tr>
                        <td class="text-start">
                            @if($row['student_id'])
                                <a href="{{ $detailUrl }}" class="student-link text-dark fw-semibold text-decoration-none" title="{{ __('عرض أرصدة الطالب') }}">
                                    <span class="fw-bold text-primary me-1">[{{ $row['code'] ?? ('#' . $row['student_id']) }}]</span>
                                    <span>{{ $row['student'] }}</span>
                                </a>
                            @elseif(($row['code'] ?? '') !== '' && ($row['code'] ?? '') !== $row['student'])
                                <span class="fw-bold text-primary me-1">[{{ $row['code'] }}]</span>
                                <span class="text-dark fw-semibold">{{ $row['student'] }}</span>
                            @else
                                <span class="fw-bold text-primary">{{ $row['student'] }}</span>
                            @endif
                            <small class="text-muted ms-1">({{ $row['documents_count'] }} {{ __('حركة') }})</small>
                            @if(!empty($row['is_deleted']))
                                <span class="badge bg-label-secondary ms-1" style="font-size: 10px;">{{ __('منسحب / محذوف') }}</span>
                            @endif
                            @if($row['parent'] && $row['parent'] !== '—')
                                <small class="text-muted ms-1">({{ $row['parent'] }})</small>
                            @endif
                        </td>
                        <td class="text-end border-start text-secondary">
                            {{ $row['opening_debit'] > 0 ? number_format($row['opening_debit'], 2) : '—' }}
                        </td>
                        <td class="text-end border-end text-secondary">
                            {{ $row['opening_credit'] > 0 ? number_format($row['opening_credit'], 2) : '—' }}
                        </td>
                        <td class="text-end text-dark">
                            {{ $row['period_debit'] > 0 ? number_format($row['period_debit'], 2) : '—' }}
                        </td>
                        <td class="text-end border-end text-dark">
                            {{ $row['period_credit'] > 0 ? number_format($row['period_credit'], 2) : '—' }}
                        </td>
                        <td class="text-end fw-bold text-dark">
                            {{ $row['closing_debit'] > 0 ? number_format($row['closing_debit'], 2) : '—' }}
                        </td>
                        <td class="text-end fw-bold text-dark">
                            {{ $row['closing_credit'] > 0 ? number_format($row['closing_credit'], 2) : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            {{ __('لا توجد حركات أو أرصدة طلاب تطابق معايير الفلترة.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>

            @if(!empty($rows))
                <tfoot>
                    <tr class="table-light fw-bold border-top border-dark border-2">
                        <td class="text-center py-3 text-dark">
                            <div class="d-flex align-items-center justify-content-between px-2">
                                <span>{{ __('Grand Total') }} ({{ $summary['students_count'] }})</span>
                                @if(!empty($reconciliation['is_reconciled']))
                                    <span class="text-success font-11">✔ {{ __('مطابق للأستاذ العام') }}</span>
                                @elseif(isset($reconciliation['gl_net']))
                                    <span class="text-danger font-11">⚠ {{ __('الأستاذ العام:') }} {{ number_format($reconciliation['gl_net'], 2) }} ({{ __('الفرق:') }} {{ number_format($reconciliation['difference'], 2) }})</span>
                                @endif
                            </div>
                        </td>
                        <td class="text-end border-start py-3 text-dark text-nowrap">
                            {{ number_format($summary['opening_debit'], 2) }}
                        </td>
                        <td class="text-end border-end py-3 text-dark text-nowrap">
                            {{ number_format($summary['opening_credit'], 2) }}
                        </td>
                        <td class="text-end py-3 text-dark text-nowrap">
                            {{ number_format($summary['period_debit'], 2) }}
                        </td>
                        <td class="text-end border-end py-3 text-dark text-nowrap">
                            {{ number_format($summary['period_credit'], 2) }}
                        </td>
                        <td class="text-end py-3 text-dark text-nowrap">
                            {{ number_format($summary['closing_debit'], 2) }}
                        </td>
                        <td class="text-end py-3 text-dark text-nowrap">
                            {{ number_format($summary['closing_credit'], 2) }}
                        </td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;

    $('#quickDateFilters button').on('click', function () {
        $('#quickDateFilters button').removeClass('active');
        $(this).addClass('active');

        const range = $(this).data('range');
        const today = new Date();
        const formatDate = d => {
            const y = d.getFullYear();
            const m = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return `${y}-${m}-${day}`;
        };

        if (range === 'all') {
            $('#filter_from_date').val('2000-01-01');
            $('#filter_to_date').val(formatDate(today));
        } else if (range === 'today') {
            $('#filter_from_date').val(formatDate(today));
            $('#filter_to_date').val(formatDate(today));
        } else if (range === 'month') {
            const first = new Date(today.getFullYear(), today.getMonth(), 1);
            $('#filter_from_date').val(formatDate(first));
            $('#filter_to_date').val(formatDate(today));
        } else if (range === 'quarter') {
            const qMonth = Math.floor(today.getMonth() / 3) * 3;
            const first = new Date(today.getFullYear(), qMonth, 1);
            $('#filter_from_date').val(formatDate(first));
            $('#filter_to_date').val(formatDate(today));
        } else if (range === 'year') {
            const first = new Date(today.getFullYear(), 0, 1);
            $('#filter_from_date').val(formatDate(first));
            $('#filter_to_date').val(formatDate(today));
        }

        $('#filterForm').submit();
    });

    $('#filter_source, #filter_branch_id, #filter_nursery_id, #filter_balance_filter, #filter_from_date, #filter_to_date').on('change', function () {
        $('#filterForm').submit();
    });

    $('#btnResetFilters').on('click', function () {
        window.location.href = "{{ route('accounting.reports.students-trial-balance') }}";
    });
});
</script>
@endsection
