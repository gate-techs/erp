@extends('layouts/contentNavbarLayout')

@php
    $isCounts = $screen === 'inventory.counts';
    $title = $isCounts ? __('Stock Counts') : __('Issue and Transfer');
@endphp

@section('title', $title . ' - ' . config('variables.templateName'))

@section('content')
<x-inventory::stock-header :title="$title" :icon="$isCounts ? 'bx-list-check' : 'bx-transfer'">
    @can('inventory.stock-settings.view')
        <a href="{{ route('inventory.stock-settings.edit', ['entity_id' => $selectedEntity?->id]) }}" class="btn btn-outline-secondary"><i class="icon-base bx bx-cog me-1"></i> {{ __('Inventory Settings') }}</a>
    @endcan
    @can($screen . '.create')
        @foreach(array_reverse($types) as $type)
            <a href="{{ route($screen . '.create', ['type' => $type, 'entity_id' => $selectedEntity?->id]) }}" data-create class="btn {{ $loop->last ? 'btn-primary' : 'btn-outline-primary' }}">
                <i class="icon-base bx bx-plus me-1"></i> {{ __('New: :type', ['type' => $typeLabels[$type]]) }}
            </a>
        @endforeach
    @endcan
</x-inventory::stock-header>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-body py-3">
        <div class="row g-3 align-items-end" id="stockFilters">
            @if($entities->count() > 1)
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="form-label small fw-semibold" for="filter_entity_id">{{ __('Accounting Entity') }}</label>
                    <select id="filter_entity_id" class="form-select select2" data-control="select2">
                        @foreach($entities as $entity)
                            <option value="{{ $entity->id }}" @selected($selectedEntity?->id === $entity->id)>{{ $entity->name }}</option>
                        @endforeach
                    </select>
                </div>
            @else
                <input type="hidden" id="filter_entity_id" value="{{ $selectedEntity?->id }}">
            @endif
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label small fw-semibold" for="filter_warehouse_id">{{ __('Warehouse') }}</label>
                <select id="filter_warehouse_id" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('All Warehouses') }}">
                    <option value="">{{ __('All Warehouses') }}</option>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small fw-semibold" for="filter_type">{{ __('Type') }}</label>
                <select id="filter_type" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('All') }}">
                    <option value="">{{ __('All') }}</option>
                    @foreach($types as $type)<option value="{{ $type }}">{{ $typeLabels[$type] }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small fw-semibold" for="filter_status">{{ __('Status') }}</label>
                <select id="filter_status" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('All') }}">
                    <option value="">{{ __('All') }}</option>
                    <option value="draft">{{ __('Draft') }}</option>
                    <option value="posted">{{ __('Posted') }}</option>
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small fw-semibold" for="filter_from_date">{{ __('From Date') }}</label>
                <input type="date" id="filter_from_date" class="form-control" value="{{ $fromDate }}">
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small fw-semibold" for="filter_to_date">{{ __('To Date') }}</label>
                <input type="date" id="filter_to_date" class="form-control" value="{{ $toDate }}">
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-datatable table-responsive">
        <table id="stockTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th>{{ __('Number') }}</th>
                    <th>{{ __('Date') }}</th>
                    <th>{{ __('Type') }}</th>
                    <th>{{ __('Warehouse') }}</th>
                    @unless($isCounts)<th>{{ __('Reason and Recipient') }}</th>@endunless
                    <th class="text-end">{{ __('Items') }}</th>
                    <th class="text-end">{{ $isCounts ? __('Value of the Difference') : __('Cost') }}</th>
                    <th class="text-center">{{ __('Status') }}</th>
                    <th class="text-center">{{ __('Actions') }}</th>
                </tr>
            </thead>
        </table>
    </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery;
    const fields = ['entity_id', 'warehouse_id', 'type', 'status', 'from_date', 'to_date'];
    const table = $('#stockTable').DataTable({
        processing: true,
        serverSide: true,
        pageLength: 25,
        order: [[1, 'desc'], [0, 'desc']],
        ajax: {
            url: @json(route($screen . '.data')),
            data: d => fields.forEach(field => { d[field] = $('#filter_' + field).val(); })
        },
        columns: [
            { data: 'number', name: 'number' },
            { data: 'document_date', name: 'document_date', searchable: false },
            { data: 'type_label', orderable: false, searchable: false },
            { data: 'warehouse', orderable: false, searchable: false },
            @unless($isCounts){ data: 'details', orderable: false, searchable: false },@endunless
            { data: 'lines_count', orderable: false, searchable: false, className: 'text-end' },
            { data: 'total_amount', name: 'total_amount', searchable: false, className: 'text-end' },
            { data: 'status_badge', orderable: false, searchable: false, className: 'text-center' },
            { data: 'actions', orderable: false, searchable: false, className: 'text-center' }
        ]
    });

    $('#stockFilters').on('change', 'select, input', function () {
        // The warehouses and the open year belong to the entity
        if (this.id === 'filter_entity_id') location.search = '?entity_id=' + this.value;
        else table.ajax.reload();
    });
});
</script>
@endsection
