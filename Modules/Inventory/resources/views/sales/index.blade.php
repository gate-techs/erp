@extends('layouts/contentNavbarLayout')

@section('title', __('Sales Invoices') . ' - ' . config('variables.templateName'))

@section('page-style')
<style>
#salesResults.is-loading { opacity: 0.5; pointer-events: none; }
.sale-amount { font-variant-numeric: tabular-nums; }
.sale-text { max-width: 200px; }
#salesResults :is(th, td) { padding-inline: 0.7rem; }
</style>
@endsection

@php
    $lists = [
        ['income_account_id', __('Item / income account'), __('All'), $incomeAccounts],
        ['payment', __('Payment'), __('All'), $payments],
        ['status', __('Status'), __('All statuses'), $statuses],
    ];
@endphp

@section('content')
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('Sales Invoices') }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Sales Invoices') }}</li>
            </ol>
        </nav>
    </div>

    @can('inventory.sales.create')
        <a href="{{ route('inventory.sales.create', array_filter(['entity_id' => $filters['entity_id']])) }}" class="btn btn-primary">
            <i class="bx bx-plus me-1"></i> {{ __('New sales invoice') }}
        </a>
    @endcan
</div>

@include('accounting::vouchers._alerts')

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between gap-3">
        <h6 class="fw-bold mb-0 text-heading">{{ __('Filter the invoices') }}
            <span class="spinner-border spinner-border-sm text-primary ms-2" role="status" data-live-loading hidden><span class="visually-hidden">{{ __('Loading...') }}</span></span>
        </h6>
        <a href="{{ route('inventory.sales.index') }}" class="btn btn-label-secondary btn-sm">{{ __('Reset') }}</a>
    </div>

    <form method="GET" action="{{ route('inventory.sales.index') }}" class="card-body pt-3 pb-3"
          data-live-report="#salesResults" data-error="{{ __('The report could not be loaded. Check the connection and try again.') }}">
        <div class="row g-3">
            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_entity_id">{{ __('Accounting Entity') }}</label>
                <select id="filter_entity_id" name="entity_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('All Entities') }}" data-allow-clear="true">
                    <option value="">{{ __('All Entities') }}</option>
                    @foreach($entities as $entity)
                        <option value="{{ $entity->id }}" @selected($filters['entity_id'] === $entity->id)>{{ $entity->name }} ({{ $entity->code }})</option>
                    @endforeach
                </select>
            </div>

            @include('accounting::reports._fiscal-year-filter', ['wholeYear' => true])

            @include('accounting::cost-centers._filter')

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

            @foreach(['from_date' => __('From Date'), 'to_date' => __('To Date')] as $field => $label)
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_{{ $field }}">{{ $label }}</label>
                    <input type="text" name="{{ $field }}" id="filter_{{ $field }}" class="form-control js-flatpickr-date js-filter-date" value="{{ $filters[$field] }}" placeholder="YYYY-MM-DD" autocomplete="off">
                </div>
            @endforeach

            <x-accounting::report-search server :result="$filters['search'] !== '' ? ['count' => $rows->total(), 'is_truncated' => false] : null"
                :placeholder="__('Invoice number, customer or item...')" />
        </div>
    </form>
</div>

<div id="salesResults">
    @include('inventory::sales._results')
</div>
@endsection

@section('page-script')
<script src="{{ asset('assets/js/report-live.js') }}?v={{ filemtime(public_path('assets/js/report-live.js')) }}"></script>
@endsection
