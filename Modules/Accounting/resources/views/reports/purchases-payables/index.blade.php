@extends('layouts/contentNavbarLayout')

@section('title', __('Purchases and Supplier Payables') . ' - ' . config('variables.templateName'))

@section('content')
<x-accounting::report-drill />
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('Purchases and Supplier Payables') }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Purchases and Supplier Payables') }}</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex align-items-center gap-2">
        @can('accounting.reports.export')
            <a href="{{ route('accounting.reports.purchases-payables.export', request()->all()) }}" class="btn btn-label-success">
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
        @endcan
        <x-accounting::report-print-button route="accounting.reports.purchases-payables.print" :templates="$printTemplates" orientation="landscape" />
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('accounting.reports.purchases-payables') }}">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Accounting Entity') }}</label>
                    <select name="entity_id" class="select2 form-select">
                        <option value="">{{ __('All Entities') }}</option>
                        @foreach($entities as $entity)
                            <option value="{{ $entity->id }}" @selected((string) request('entity_id') === (string) $entity->id)>{{ $entity->name }}</option>
                        @endforeach
                    </select>
                </div>

                @include('accounting::reports._fiscal-year-filter')
                @include('accounting::reports._cost-center-field', ['columnClass' => 'col-12 col-sm-6 col-md-3'])
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Supplier') }}</label>
                    <select name="supplier_id" class="select2 form-select">
                        <option value="">{{ __('All Suppliers') }}</option>
                        @foreach($supplierOptions as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) request('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('From Date') }}</label>
                    <input type="date" name="from_date" class="form-control" value="{{ $filters['from_date'] }}">
                </div>
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('To Date') }}</label>
                    <input type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] }}">
                </div>
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Payment Type') }}</label>
                    <select name="payment_type" class="select2 form-select">
                        <option value="all">{{ __('All') }}</option>
                        <option value="cash" @selected($filters['payment_type'] === 'cash')>{{ __('Cash') }}</option>
                        <option value="credit" @selected($filters['payment_type'] === 'credit')>{{ __('Credit') }}</option>
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Payment Status') }}</label>
                    <select name="payment_status" class="select2 form-select">
                        <option value="all">{{ __('All') }}</option>
                        <option value="unpaid" @selected($filters['payment_status'] === 'unpaid')>{{ __('Unpaid') }}</option>
                        <option value="partial" @selected($filters['payment_status'] === 'partial')>{{ __('Partially Paid') }}</option>
                        <option value="paid" @selected($filters['payment_status'] === 'paid')>{{ __('Paid') }}</option>
                    </select>
                </div>

                <x-accounting::report-search submit />
            </div>
        </form>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0">{{ __('Purchase Invoices') }}</h5></div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead>
                <tr>
                    <th>{{ __('Invoice Number') }}</th>
                    <th>{{ __('Supplier Invoice') }}</th>
                    <th>{{ __('Supplier') }}</th>
                    <th>{{ __('Invoice Date') }}</th>
                    <th>{{ __('Due Date') }}</th>
                    <th>{{ __('Payment Type') }}</th>
                    <th class="text-end">{{ __('Subtotal') }}</th>
                    <th class="text-end">{{ __('Discount') }}</th>
                    <th class="text-end">{{ __('Total') }}</th>
                    <th class="text-end">{{ __('Paid') }}</th>
                    <th class="text-end">{{ __('Remaining') }}</th>
                    <th>{{ __('Payment Status') }}</th>
                    <th>{{ __('Journal Entry') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr class="{{ $row['is_overdue'] ? 'table-danger' : '' }}" data-drill="{{ \Modules\Accounting\Support\LedgerLink::purchaseInvoice($row['id']) }}">
                        <td class="fw-semibold font-monospace small">{{ $row['invoice_number'] }}</td>
                        <td class="font-monospace small">{{ $row['supplier_invoice_number'] ?: '—' }}</td>
                        <td>{{ $row['supplier'] }}</td>
                        <td>{{ $row['invoice_date'] }}</td>
                        <td>{{ $row['due_date'] ?: '—' }}</td>
                        <td>{{ $row['payment_type'] === 'cash' ? __('Cash') : __('Credit') }}</td>
                        <td class="text-end">{{ number_format($row['subtotal'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['discount'], 3) }}</td>
                        <td class="text-end fw-semibold">{{ number_format($row['total'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['paid'], 3) }}</td>
                        <td class="text-end {{ $row['remaining'] > 0 ? 'text-danger fw-semibold' : '' }}">{{ number_format($row['remaining'], 3) }}</td>
                        <td>
                            <span class="badge bg-label-{{ $row['payment_status'] === 'paid' ? 'success' : ($row['payment_status'] === 'partial' ? 'warning' : 'danger') }}">
                                {{ $row['payment_status'] === 'paid' ? __('Paid') : ($row['payment_status'] === 'partial' ? __('Partially Paid') : __('Unpaid')) }}
                            </span>
                        </td>
                        <td class="font-monospace small">@if($row['entry_id'])<a href="{{ route('accounting.journal-entries.show', $row['entry_id']) }}" target="_blank">{{ $row['entry_number'] }}</a>@else — @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="13" class="text-center text-muted py-4">{{ __('No purchase invoices match these filters.') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="fw-bold">
                    <td colspan="6">{{ __('Total') }}</td>
                    <td class="text-end">{{ number_format($summary['subtotal'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['discount'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['total'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['paid'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['remaining'], 3) }}</td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0">{{ __('Supplier Payables') }} ({{ $summary['suppliers_count'] }} {{ __('suppliers') }})</h5></div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead>
                <tr>
                    <th>{{ __('Supplier Code') }}</th>
                    <th>{{ __('Supplier') }}</th>
                    <th class="text-center">{{ __('Invoices') }}</th>
                    <th class="text-end">{{ __('Total') }}</th>
                    <th class="text-end">{{ __('Paid') }}</th>
                    <th class="text-end">{{ __('Remaining') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($suppliers as $row)
                    <tr data-drill="{{ $row['supplier_id'] ? \Modules\Accounting\Support\LedgerLink::statement(['party' => 'supplier:' . $row['supplier_id']]) : '' }}">
                        <td class="font-monospace small">{{ $row['code'] ?: '—' }}</td>
                        <td>{{ $row['supplier'] }}</td>
                        <td class="text-center">{{ $row['invoices_count'] }}</td>
                        <td class="text-end">{{ number_format($row['total'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['paid'], 3) }}</td>
                        <td class="text-end fw-semibold {{ $row['remaining'] > 0 ? 'text-danger' : '' }}">{{ number_format($row['remaining'], 3) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">{{ __('No supplier activity in this period.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
