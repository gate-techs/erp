@extends('layouts/contentNavbarLayout')

@section('title', __('Fixed Assets') . ' - ' . config('variables.templateName'))

@section('content')
@php
    $locale = app()->getLocale();
    $currency = $selectedEntity?->currency ?? 'KWD';
@endphp

<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-buildings text-primary font-24"></i>
            <span>{{ __('Fixed Assets') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.dashboard') }}">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Fixed Assets') }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('accounting.fixed-assets.categories.index') }}" class="btn btn-outline-secondary">
            <i class="icon-base bx bx-category me-1"></i>
            <span>{{ __('Asset Categories') }}</span>
        </a>
        @can('accounting.fixed-assets.create')
            <a href="{{ route('accounting.fixed-assets.create', ['entity_id' => $selectedEntity?->id]) }}"
               class="btn btn-primary d-flex align-items-center gap-2 shadow-sm">
                <i class="icon-base bx bx-plus font-18"></i>
                <span>{{ __('Add Fixed Asset') }}</span>
            </a>
        @endcan
    </div>
</div>

<!-- Alerts -->
@if(session('success'))
    <div class="alert alert-success alert-dismissible d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-check-circle me-2 font-20"></i>
        <div>{{ session('success') }}</div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(isset($errors) && $errors->any())
    <div class="alert alert-danger alert-dismissible d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-error-circle me-2 font-20"></i>
        <div>
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

<!-- Filters Card -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body py-3">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label fw-semibold text-heading small mb-1">{{ __('Accounting Entity') }}</label>
                <select id="filter_entity_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('All Entities') }}" data-allow-clear="true">
                    <option value="">{{ __('All Entities') }}</option>
                    @foreach($entities as $entity)
                        <option value="{{ $entity->id }}" @selected($selectedEntity?->id === $entity->id)>
                            {{ $entity->translate($locale)?->name ?? $entity->translate('ar')?->name ?? $entity->code }} ({{ $entity->code }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label fw-semibold text-heading small mb-1">{{ __('Status') }}</label>
                <select id="filter_status" class="form-select select2" data-control="select2" data-placeholder="{{ __('All Statuses') }}" data-allow-clear="true">
                    <option value="">{{ __('All Statuses') }}</option>
                    @foreach($statuses as $st)
                        <option value="{{ $st->value }}">{{ $st->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label fw-semibold text-heading small mb-1">{{ __('Cost Center') }}</label>
                <select id="filter_cost_center_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('All Cost Centers') }}" data-allow-clear="true">
                    <option value="">{{ __('All Cost Centers') }}</option>
                    @foreach($costCenters as $cc)
                        <option value="{{ $cc->id }}">{{ $cc->code }} — {{ $cc->translate($locale)?->name ?? $cc->translate('ar')?->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <button type="button" id="btnResetFilters" class="btn btn-label-secondary btn-sm w-100 d-flex align-items-center justify-content-center gap-1 shadow-xs" style="height:38px">
                    <i class="icon-base bx bx-reset font-18"></i>
                    <span class="fw-semibold">{{ __('Reset Filters') }}</span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Fixed Assets DataTable -->
<div class="card shadow-sm border-0">
    <div class="card-datatable table-responsive">
        <table id="fixedAssetsTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th class="text-center" style="width:50px">#</th>
                    <th style="min-width:220px">{{ __('Asset Name') }}</th>
                    <th style="min-width:200px">{{ __('Asset Account') }}</th>
                    <th class="text-center">{{ __('Purchase Date') }}</th>
                    <th class="text-end">{{ __('Purchase Cost') }}</th>
                    <th class="text-end">{{ __('Accumulated Dep.') }}</th>
                    <th class="text-end">{{ __('Net Book Value') }}</th>
                    <th class="text-center">{{ __('Life (Months)') }}</th>
                    <th class="text-center">{{ __('Status') }}</th>
                    <th class="text-center" style="width:110px">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    const dataUrl = "{{ route('accounting.fixed-assets.data') }}";

    const table = $('#fixedAssetsTable').DataTable({
        processing: true,
        serverSide: true,
        pageLength: 10,
        order: [[3, 'desc']],
        ajax: {
            url: dataUrl,
            data: function (d) {
                d.entity_id = $('#filter_entity_id').val();
                d.status = $('#filter_status').val();
                d.cost_center_id = $('#filter_cost_center_id').val();
            }
        },
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center' },
            { data: 'asset_info', name: 'asset_info' },
            { data: 'asset_account', name: 'asset_account', orderable: false, searchable: false },
            { data: 'purchase_date', name: 'purchase_date', className: 'text-center' },
            { data: 'purchase_cost', name: 'purchase_cost', className: 'text-end' },
            { data: 'accumulated_depreciation', name: 'accumulated_depreciation', className: 'text-end' },
            { data: 'net_book_value', name: 'net_book_value', orderable: false, searchable: false, className: 'text-end' },
            { data: 'useful_life_months', name: 'useful_life_months', className: 'text-center' },
            { data: 'status_badge', name: 'status', orderable: false, searchable: false, className: 'text-center' },
            { data: 'actions', name: 'actions', orderable: false, searchable: false, className: 'text-center' }
        ],
        language: {
            search: "{{ __('Search') }}:",
            lengthMenu: "{{ __('Show') }} _MENU_ {{ __('entries') }}",
            info: "{{ __('Showing') }} _START_ {{ __('to') }} _END_ {{ __('of') }} _TOTAL_ {{ __('entries') }}",
            infoEmpty: "{{ __('No fixed assets registered yet.') }}",
            emptyTable: "{{ __('No fixed assets registered yet.') }}",
            processing: "{{ __('Loading...') }}"
        }
    });

    $('#filter_entity_id, #filter_status, #filter_cost_center_id').on('change', function () {
        table.ajax.reload();
    });

    $('#btnResetFilters').on('click', function () {
        $('#filter_status').val('').trigger('change');
        $('#filter_cost_center_id').val('').trigger('change');
        table.search('').draw();
    });
});
</script>
@endsection
