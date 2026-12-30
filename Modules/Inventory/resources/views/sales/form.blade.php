@extends('layouts/contentNavbarLayout')

@php
    $title = $invoice ? __('Sales Invoice') . ' ' . $invoice->invoice_number : __('New sales invoice');
    $value = fn (string $field) => old($field, $invoice?->{$field});
    $lines = old('lines', $invoice ? $invoice->lines->map(fn ($line) => [
        'item_id' => $line->item_id,
        'code' => $line->item?->code,
        'name' => $line->item?->name,
        'unit' => $line->item?->unit?->name,
        'description' => $line->description,
        'quantity' => (float) $line->quantity,
        'unit_price' => (float) $line->unit_price,
        'income_account_id' => $line->income_account_id,
    ])->all() : []);
    $form = [
        'itemsUrl' => route('inventory.sales.items'),
        'studentsUrl' => route('inventory.sales.students'),
        'createUrl' => route('inventory.sales.create'),
        'entityId' => $entity?->id,
        'lines' => is_array($lines) ? array_values($lines) : (json_decode((string) $lines, true) ?: []),
        'texts' => [
            'pick' => __('Add an item by its code or name'),
            'first' => __('Choose the warehouse first'),
            'student' => __('Name, code or civil ID...'),
            'description' => __('What is this line for?'),
            'quantity' => __('Quantity'),
            'price' => __('Price'),
            'account' => __('Income account'),
            'remove' => __('Remove'),
            'empty' => __('Add at least one line.'),
            'failed' => __('The items could not be loaded. Try again.'),
        ],
    ];
@endphp

@section('title', $title . ' - ' . config('variables.templateName'))

@section('page-style')
<style>
    #saleLines :is(th, td) { vertical-align: middle; }
    #saleLines .js-quantity, #saleLines .js-price { min-width: 95px; }
    #saleLines .js-description { min-width: 220px; }
    #saleLines .js-account + .select2-container { min-width: 230px; }
</style>
@endsection

@section('content')
<x-inventory::stock-header :title="$title" icon="bx-receipt" :trail="[__('Sales Invoices') => route('inventory.sales.index')]">
    <a href="{{ $invoice ? route('inventory.sales.show', $invoice->id) : route('inventory.sales.index') }}" class="btn btn-outline-secondary"><i class="icon-base bx bx-arrow-back me-1"></i> {{ __('Back') }}</a>
</x-inventory::stock-header>

@if(!$entity)
    <div class="alert alert-info">{{ __('Please create an accounting entity first.') }}</div>
@else
<form method="POST" action="{{ $invoice ? route('inventory.sales.update', $invoice->id) : route('inventory.sales.store') }}" id="saleForm">
    @csrf
    @if($invoice) @method('PUT') @endif
    <input type="hidden" name="lines" id="linesField">

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <div class="row g-3">
                @if(!$invoice && $entities->count() > 1)
                    <div class="col-md-6 col-lg-3">
                        <label class="form-label fw-semibold" for="entity_id">{{ __('Accounting Entity') }}</label>
                        <select name="entity_id" id="entity_id" class="form-select select2" data-control="select2">
                            @foreach($entities as $option)
                                <option value="{{ $option->id }}" @selected($entity->id === $option->id)>{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <input type="hidden" name="entity_id" value="{{ $entity->id }}">
                @endif
                <div class="col-md-6 col-lg-3">
                    <label class="form-label fw-semibold" for="invoice_date">{{ __('Date') }} <span class="text-danger">*</span></label>
                    <input type="date" name="invoice_date" id="invoice_date" class="form-control" required value="{{ old('invoice_date', ($invoice?->invoice_date ?? today())->toDateString()) }}">
                </div>
                <div class="col-md-6 col-lg-3">
                    <label class="form-label fw-semibold" for="student_id">{{ __('Student (optional)') }}</label>
                    <select name="student_id" id="student_id" class="form-select">
                        <option value=""></option>
                        @if($value('student_id'))
                            <option value="{{ $value('student_id') }}" selected>{{ $value('customer_name') }}</option>
                        @endif
                    </select>
                </div>
                <div class="col-md-6 col-lg-3">
                    <label class="form-label fw-semibold" for="customer_name">{{ __('Customer name') }} <span class="text-danger">*</span></label>
                    <input type="text" name="customer_name" id="customer_name" class="form-control" maxlength="191" required value="{{ $value('customer_name') }}" aria-describedby="customerHelp">
                    <div class="form-text" id="customerHelp">{{ __('Choosing a student fills it. Anyone else can be written.') }}</div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <label class="form-label fw-semibold" for="warehouse_id">{{ __('Warehouse') }}</label>
                    <select name="warehouse_id" id="warehouse_id" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('Choose the warehouse.') }}">
                        <option value="">{{ __('Choose the warehouse.') }}</option>
                        @foreach($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((int) $value('warehouse_id') === $warehouse->id)>{{ $warehouse->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6 col-lg-3">
                    <label class="form-label fw-semibold" for="cost_center_id">{{ __('Cost Center') }}</label>
                    @include('accounting::cost-centers._select', ['selected' => $value('cost_center_id'), 'emptyLabel' => __('Cost center of the warehouse')])
                </div>
                <div class="col-md-12 col-lg-3">
                    <label class="form-label fw-semibold" for="notes">{{ __('Notes') }}</label>
                    <input type="text" name="notes" id="notes" class="form-control" maxlength="1000" value="{{ $value('notes') }}">
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header border-bottom py-3">
            <div class="row g-2 align-items-center">
                <div class="col-12 col-lg-6">
                    <select id="itemPicker" class="form-select" disabled aria-label="{{ __('Add an item') }}"><option value="">{{ __('Choose the warehouse first') }}</option></select>
                </div>
                <div class="col-12 col-lg-6 d-flex justify-content-lg-end">
                    <button type="button" class="btn btn-outline-primary" id="btnFreeLine"><i class="icon-base bx bx-plus me-1"></i> {{ __('Add a line without a stock item') }}</button>
                </div>
            </div>
            <div class="alert alert-info mt-3 mb-0 d-none" id="emptyStock" role="status">{{ __('This warehouse has no stock. Record its opening count first, or add lines without a stock item.') }}</div>
            <div class="alert alert-danger mt-3 mb-0 d-none" id="linesErrors" role="alert"></div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm mb-0" id="saleLines">
                <thead>
                    <tr>
                        <th style="width: 48px">#</th>
                        <th>{{ __('Item') }}</th>
                        <th>{{ __('Unit') }}</th>
                        <th class="text-end">{{ __('Available') }}</th>
                        <th style="width: 120px">{{ __('Quantity') }}</th>
                        <th style="width: 130px">{{ __('Price') }}</th>
                        <th class="text-end">{{ __('Total') }}</th>
                        <th>{{ __('Income account') }}</th>
                        <th style="width: 48px"></th>
                    </tr>
                </thead>
                <tbody></tbody>
                <tfoot class="fw-bold">
                    <tr>
                        <td colspan="6">{{ __('Total') }}</td>
                        <td class="text-end"><span dir="ltr" id="linesTotal">0.000</span></td>
                        <td colspan="2">{{ $entity->currency }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="{{ $invoice ? route('inventory.sales.show', $invoice->id) : route('inventory.sales.index') }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
        <button type="submit" class="btn btn-primary px-4"><i class="icon-base bx bx-save me-1"></i> {{ __('Save Draft') }}</button>
    </div>
</form>
<template id="accountOptions">
    <option value="">{{ __('From the settings') }}</option>
    @foreach($accounts as $account)<option value="{{ $account->id }}">[{{ $account->code }}] {{ $account->name }}</option>@endforeach
</template>
<script type="application/json" id="saleData">{!! json_encode($form, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
@endif
@endsection

@section('page-script')
<script src="{{ asset('assets/js/sales-invoice-form.js') }}?v={{ filemtime(public_path('assets/js/sales-invoice-form.js')) }}"></script>
@endsection
