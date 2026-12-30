@extends('layouts/contentNavbarLayout')

@section('title', __('Purchase Invoices') . ' - ' . config('variables.templateName'))

@section('content')
@php $locale = app()->getLocale(); @endphp

<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-cart-alt text-primary font-24"></i>
            <span>{{ __('Purchase Invoices') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('inventory.dashboard') }}">{{ __('Inventory') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Purchase Invoices') }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex gap-2">
        @can('accounting.posting-rules.view')
            <a href="{{ route('accounting.posting-rules.index', ['entity_id' => $selectedEntity?->id]) }}" class="btn btn-outline-secondary">
                <i class="icon-base bx bx-git-compare me-1"></i>
                <span>{{ __('Account Routing Settings') }}</span>
            </a>
        @endcan

        @can('inventory.purchases.create')
            <a href="{{ route('inventory.purchases.create', ['entity_id' => $selectedEntity?->id]) }}"
               class="btn btn-primary d-flex align-items-center gap-2 shadow-sm">
                <i class="icon-base bx bx-plus font-18"></i>
                <span>{{ __('New Purchase Invoice') }}</span>
            </a>
        @endcan
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-check-circle me-2 font-20"></i>
        <div>{{ session('success') }}</div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

<!-- Filters -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body py-3">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label fw-semibold text-heading small mb-1">{{ __('Accounting Entity') }}</label>
                <select id="filter_entity_id" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('All Entities') }}">
                    <option value="">{{ __('All Entities') }}</option>
                    @foreach($entities as $entity)
                        <option value="{{ $entity->id }}" @selected($selectedEntity?->id === $entity->id)>
                            {{ $entity->translate($locale)?->name ?? $entity->translate('ar')?->name ?? $entity->code }} ({{ $entity->code }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_status">{{ __('Invoice Status') }}</label>
                <select id="filter_status" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('All') }}">
                    <option value="">{{ __('All') }}</option>
                    <option value="draft">{{ __('Draft') }}</option>
                    <option value="posted">{{ __('Posted') }}</option>
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label fw-semibold text-heading small mb-1">{{ __('Supplier') }}</label>
                <select id="filter_supplier_id" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('All Suppliers') }}">
                    <option value="">{{ __('All Suppliers') }}</option>
                    @foreach($suppliers as $sup)
                        <option value="{{ $sup->id }}">{{ $sup->code }} — {{ $sup->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1">{{ __('Payment Type') }}</label>
                <select id="filter_payment_type" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('All') }}">
                    <option value="">{{ __('All') }}</option>
                    <option value="credit">{{ __('Credit Payment') }}</option>
                    <option value="cash">{{ __('Cash') }}</option>
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1">{{ __('Payment Status') }}</label>
                <select id="filter_payment_status" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('All Statuses') }}">
                    <option value="">{{ __('All Statuses') }}</option>
                    <option value="unpaid">{{ __('Unpaid') }}</option>
                    <option value="partial">{{ __('Partially Paid') }}</option>
                    <option value="paid">{{ __('Paid') }}</option>
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-2">
                <button type="button" id="btnResetFilters" class="btn btn-label-secondary btn-sm w-100 d-flex align-items-center justify-content-center gap-1" style="height:38px">
                    <i class="icon-base bx bx-reset font-18"></i>
                    <span class="fw-semibold">{{ __('Reset Filters') }}</span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- DataTable -->
<div class="card shadow-sm border-0">
    <div class="card-datatable table-responsive">
        <table id="purchasesTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th class="text-center" style="width:50px">#</th>
                    <th>{{ __('Invoice #') }}</th>
                    <th>{{ __('Supplier') }}</th>
                    <th class="text-center">{{ __('Date') }}</th>
                    <th class="text-center">{{ __('Type') }}</th>
                    <th class="text-end">{{ __('Total') }}</th>
                    <th class="text-end">{{ __('Paid') }}</th>
                    <th class="text-end">{{ __('Remaining') }}</th>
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
    const table = $('#purchasesTable').DataTable({
        processing: true,
        serverSide: true,
        pageLength: 10,
        order: [[3, 'desc']],
        ajax: {
            url: "{{ route('inventory.purchases.data') }}",
            data: function (d) {
                d.entity_id = $('#filter_entity_id').val();
                d.supplier_id = $('#filter_supplier_id').val();
                d.payment_type = $('#filter_payment_type').val();
                d.payment_status = $('#filter_payment_status').val();
                d.status = $('#filter_status').val();
            }
        },
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center' },
            { data: 'invoice_info', name: 'invoice_info' },
            { data: 'supplier_name', name: 'supplier_id', orderable: false, searchable: false },
            { data: 'invoice_date', name: 'invoice_date', className: 'text-center' },
            { data: 'payment_type_badge', name: 'payment_type', orderable: false, searchable: false, className: 'text-center' },
            { data: 'total_amount', name: 'total_amount', className: 'text-end' },
            { data: 'paid_amount', name: 'paid_amount', className: 'text-end' },
            { data: 'remaining_amount', name: 'remaining_amount', orderable: false, searchable: false, className: 'text-end' },
            { data: 'payment_status_badge', name: 'payment_status', orderable: false, searchable: false, className: 'text-center' },
            { data: 'actions', name: 'actions', orderable: false, searchable: false, className: 'text-center' }
        ]
    });

    $('#filter_entity_id, #filter_supplier_id, #filter_payment_type, #filter_payment_status, #filter_status').on('change', function () {
        table.ajax.reload();
    });

    $('#btnResetFilters').on('click', function () {
        $('#filter_supplier_id').val('').trigger('change');
        $('#filter_payment_type').val('').trigger('change');
        $('#filter_payment_status').val('').trigger('change');
        $('#filter_status').val('').trigger('change');
        table.search('').draw();
    });
});
</script>
@endsection
