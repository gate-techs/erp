@extends('layouts/contentNavbarLayout')

@section('title', __('Registration forms') . ' - ' . config('variables.templateName'))

@section('page-style')
<style>
#formsResults.is-loading {
    opacity: 0.5;
    pointer-events: none;
}

/* KPI Summary Card */
.rf-summary-card {
    border-top: 3px solid #3730a3 !important;
}
.rf-kpi-hero {
    font-size: 2.35rem;
    font-weight: 800;
    line-height: 1.1;
    color: #1e1b4b;
    font-variant-numeric: tabular-nums;
}
.rf-kpi-amount {
    font-size: 1.65rem;
    font-weight: 700;
    line-height: 1.2;
    font-variant-numeric: tabular-nums;
}
.rf-kpi-bar {
    height: 3px;
    background-color: #e9ecef;
    border-radius: 999px;
    overflow: hidden;
}
.rf-kpi-bar-fill {
    height: 100%;
    border-radius: 999px;
    transition: width 0.3s ease;
}
.rf-dist-bar {
    display: flex;
    width: 100%;
    height: 34px;
    border-radius: 4px;
    overflow: hidden;
    background-color: #f1f5f9;
}
.rf-dist-seg {
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-weight: 700;
    font-size: 0.8125rem;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
    overflow: hidden;
    transition: width 0.3s ease;
}
.rf-dist-empty {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #94a3b8;
    font-size: 0.8125rem;
}
.rf-legend-dot {
    width: 10px;
    height: 10px;
    border-radius: 2px;
    display: inline-block;
    flex-shrink: 0;
}
.rf-breakdown-val {
    font-size: 1.25rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}
@media (min-width: 1200px) {
    .rf-kpi-col + .rf-kpi-col,
    .rf-breakdown-col + .rf-breakdown-col {
        border-inline-start: 1px solid #e5e7eb;
    }
}

/* Standard ERP DataTable overrides */
#formsTable.dataTable thead th {
    cursor: pointer;
    user-select: none;
}
/* A year is always chosen */
#filter_year + .select2 .select2-selection__clear {
    display: none;
}
</style>
@endsection

@php
    $lists = [
        ['stage', __('Stage'), __('All stages'), $stages],
        ['fee_type', __('Fee type'), __('Registration and tuition'), ['registration' => __('Registration fees'), 'tuition' => __('Tuition fees')]],
        ['status', __('Payment status'), __('All statuses'), ['paid' => __('Paid (fully or partly)'), ...$statuses]],
    ];
    $switches = ['show_student' => __('Show student details'), 'show_parents' => __('Show parents details')];
@endphp

@section('content')
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('Registration forms') }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Registration forms') }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
        @can('accounting.reports.export')
            <a href="{{ route('accounting.reports.registration-forms.export', request()->except('page')) }}" class="btn btn-label-success" data-report-export>
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
            <a href="{{ route('accounting.reports.registration-forms.export', [...request()->except('page'), 'by_branch' => 1]) }}" class="btn btn-label-success" data-report-export>
                <i class="bx bx-buildings me-1"></i> {{ __('Excel, a sheet for each branch') }}
            </a>
        @endcan
        <x-accounting::report-print-button route="accounting.reports.registration-forms.print" :templates="$printTemplates" orientation="landscape" />
    </div>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between gap-3">
        <h6 class="fw-bold mb-0 text-heading">{{ __('Filter the forms') }}
            <span class="spinner-border spinner-border-sm text-primary ms-2" role="status" data-live-loading hidden><span class="visually-hidden">{{ __('Loading...') }}</span></span>
        </h6>
        <a href="{{ route('accounting.reports.registration-forms') }}" class="btn btn-label-secondary btn-sm">{{ __('Reset') }}</a>
    </div>

    <form method="GET" action="{{ route('accounting.reports.registration-forms') }}" class="card-body pt-3 pb-3"
          data-live-report="#formsResults" data-error="{{ __('The report could not be loaded. Check the connection and try again.') }}">
        <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
        <input type="hidden" name="direction" value="{{ $filters['direction'] }}">
        <input type="hidden" name="per_page" value="{{ $filters['per_page'] ?? 50 }}">

        <div class="row g-3">
            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_year">{{ __('Academic year') }}</label>
                <select id="filter_year" name="year" class="form-select select2" data-control="select2">
                    @foreach($years as $year)
                        <option value="{{ $year }}" @selected($filters['year'] === $year)>{{ $year }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_cost_center_id">{{ __('Branch') }}</label>
                <select id="filter_cost_center_id" name="cost_center_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('All Branches') }}" data-allow-clear="true">
                    <option value="">{{ __('All Branches') }}</option>
                    @foreach($branches as $id => $name)
                        <option value="{{ $id }}" @selected($filters['cost_center_id'] === $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>

            @foreach($lists as [$field, $label, $all, $options])
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_{{ $field }}">{{ $label }}</label>
                    <select id="filter_{{ $field }}" name="{{ $field }}" class="form-select select2" data-control="select2" data-placeholder="{{ $all }}" data-allow-clear="true">
                        <option value="">{{ $all }}</option>
                        @foreach($options as $value => $name)
                            <option value="{{ $value }}" @selected($filters[$field] === $value)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach

            @foreach(['from_date' => __('Registered from'), 'to_date' => __('Registered to')] as $field => $label)
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_{{ $field }}">{{ $label }}</label>
                    <input type="text" name="{{ $field }}" id="filter_{{ $field }}" class="form-control js-flatpickr-date js-filter-date" value="{{ $filters[$field] }}" placeholder="YYYY-MM-DD" autocomplete="off">
                </div>
            @endforeach

            <div class="col-12 col-sm-6 col-md-3 d-flex flex-column justify-content-end gap-1">
                @foreach($switches as $field => $label)
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" name="{{ $field }}" id="filter_{{ $field }}" value="1" @checked($filters[$field])>
                        <label class="form-check-label fw-semibold text-heading small" for="filter_{{ $field }}">{{ $label }}</label>
                    </div>
                @endforeach
            </div>

            <x-accounting::report-search server :result="$filters['search'] !== '' ? ['count' => $summary['forms'], 'is_truncated' => false] : null"
                :placeholder="__('Student, form code, civil ID, parent or phone...')" />
        </div>
    </form>
</div>

<div id="formsResults">
    @include('accounting::reports.registration-forms._results')
</div>
@endsection

@section('page-script')
<script src="{{ asset('assets/js/report-live.js') }}?v={{ filemtime(public_path('assets/js/report-live.js')) }}"></script>
<script>
document.addEventListener('change', function (e) {
    const select = e.target.closest('[data-live-per-page]');
    if (!select) return;
    const form = document.querySelector('form[data-live-report]');
    if (!form) return;
    const input = form.querySelector('input[name="per_page"]');
    if (input) input.value = select.value;
    if (window.jQuery) {
        window.jQuery(form).trigger('report:reload');
    } else {
        form.submit();
    }
});

let rfSearchTimer;
document.addEventListener('input', function (e) {
    const dtSearch = e.target.closest('[data-live-dt-search]');
    if (!dtSearch) return;
    const form = document.querySelector('form[data-live-report]');
    const formSearch = form?.querySelector('input[name="search"]');
    if (!formSearch) return;
    formSearch.value = dtSearch.value;
    clearTimeout(rfSearchTimer);
    rfSearchTimer = setTimeout(function () {
        if (window.jQuery) {
            window.jQuery(form).trigger('report:reload');
        } else {
            form.submit();
        }
    }, 500);
});
</script>
@endsection
