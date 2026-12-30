@extends('layouts/contentNavbarLayout')

@section('title', __('Students withdrawn') . ' - ' . config('variables.templateName'))

@section('page-style')
<style>
#withdrawnResults.is-loading { opacity: 0.5; pointer-events: none; }
#withdrawnTable thead th { cursor: pointer; user-select: none; }
#filter_year + .select2 .select2-selection__clear { display: none; }
.wd-amount { font-variant-numeric: tabular-nums; }
.wd-text { white-space: pre-line; overflow-wrap: anywhere; }
</style>
@endsection

@php
    $route = 'accounting.reports.students-withdrawn';
    $lists = [
        ['branch', __('Branch'), __('All Branches'), $branches],
        ['stage', __('Stage'), __('All stages'), $stages],
        ['status', __('Request status'), __('All statuses'), $statuses],
    ];
@endphp

@section('content')
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('Students withdrawn') }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Students withdrawn') }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
        @can('accounting.reports.export')
            <a href="{{ route("{$route}.export", request()->except('page')) }}" class="btn btn-label-success" data-report-export>
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
        @endcan
        <x-accounting::report-print-button :route="$route . '.print'" :templates="$printTemplates" orientation="landscape" />
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success" role="alert">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between gap-3">
        <h6 class="fw-bold mb-0 text-heading">{{ __('Filter the requests') }}
            <span class="spinner-border spinner-border-sm text-primary ms-2" role="status" data-live-loading hidden><span class="visually-hidden">{{ __('Loading...') }}</span></span>
        </h6>
        <a href="{{ route($route) }}" class="btn btn-label-secondary btn-sm">{{ __('Reset') }}</a>
    </div>

    <form method="GET" action="{{ route($route) }}" class="card-body pt-3 pb-3"
          data-live-report="#withdrawnResults" data-error="{{ __('The report could not be loaded. Check the connection and try again.') }}">
        <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
        <input type="hidden" name="direction" value="{{ $filters['direction'] }}">

        <div class="row g-3">
            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_year">{{ __('Academic year') }}</label>
                <select id="filter_year" name="year" class="form-select select2" data-control="select2">
                    <option value="all" @selected($filters['year'] === 'all')>{{ __('All years') }}</option>
                    @foreach($years as $year)
                        <option value="{{ $year }}" @selected($filters['year'] === $year)>{{ $year }}</option>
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

            @foreach(['from_date' => __('Withdrawn from'), 'to_date' => __('Withdrawn to')] as $field => $label)
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_{{ $field }}">{{ $label }}</label>
                    <input type="text" name="{{ $field }}" id="filter_{{ $field }}" class="form-control js-flatpickr-date js-filter-date" value="{{ $filters[$field] }}" placeholder="YYYY-MM-DD" autocomplete="off">
                </div>
            @endforeach

            <x-accounting::report-search server :result="$filters['search'] !== '' ? ['count' => $summary['requests'], 'is_truncated' => false] : null"
                :placeholder="__('Student, code, civil ID, form or guardian...')" />
        </div>
    </form>
</div>

<div id="withdrawnResults">
    @include('accounting::reports.students.withdrawn._results')
</div>

@include('accounting::reports.students.withdrawn._review')
@endsection

@section('page-script')
<script src="{{ asset('assets/js/report-live.js') }}?v={{ filemtime(public_path('assets/js/report-live.js')) }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('reviewModal');
    const text = (name, value) => modal.querySelectorAll(`[data-field="${name}"]`).forEach(el => el.textContent = value || '—');
    const address = (form, id) => form && (form.action = form.dataset.action.replace('__ID__', id));

    modal.addEventListener('show.bs.modal', function (event) {
        const row = JSON.parse(event.relatedTarget.dataset.request);
        Object.entries(row).forEach(([name, value]) => text(name, value));
        modal.querySelectorAll('[data-if]').forEach(el => el.hidden = !row[el.dataset.if]);
        modal.querySelector('[data-field="balance"]').classList.toggle('text-danger', row.owes);
        modal.querySelectorAll('form').forEach(form => { form.reset(); address(form, row.id); });
        const date = modal.querySelector('[name="withdrawal_date"]');
        if (date) date._flatpickr ? date._flatpickr.setDate(row.withdrawal_date || @json(today()->toDateString())) : (date.value = row.withdrawal_date || @json(today()->toDateString()));
        const rejection = document.getElementById('rejectForm');
        if (rejection) bootstrap.Collapse.getOrCreateInstance(rejection, { toggle: false }).hide();
    });
});
</script>
@endsection
