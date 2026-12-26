@extends('layouts/contentNavbarLayout')

@section('title', __('Aging of Receivables and Payables') . ' - ' . config('variables.templateName'))

@section('content')
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('Aging of Receivables and Payables') }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Aging') }}</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex align-items-center gap-2">
        @can('accounting.reports.export')
            <a href="{{ route('accounting.reports.aging.export', request()->all()) }}" class="btn btn-label-success">
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
        @endcan
        @can('accounting.reports.print')
            <a href="{{ route('accounting.reports.aging.print', request()->all()) }}" target="_blank" class="btn btn-primary">
                <i class="bx bx-printer me-1"></i> {{ __('Print Report') }}
            </a>
        @endcan
    </div>
</div>

<div class="card mb-4">
    <div class="card-header bg-transparent border-bottom py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span class="fw-semibold small text-heading">{{ app()->getLocale() === 'ar' ? 'السنة المالية' : __('Fiscal Year') }}</span>
        @include('accounting::reports._fiscal-year-filter')
    </div>
    <div class="card-body">
        <form method="GET" action="{{ route('accounting.reports.aging') }}">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">{{ __('Accounting Entity') }}</label>
                    <select name="entity_id" class="form-select">
                        <option value="">{{ __('All Entities') }}</option>
                        @foreach($entities as $entity)
                            <option value="{{ $entity->id }}" @selected((string) request('entity_id') === (string) $entity->id)>{{ $entity->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('As Of Date') }}</label>
                    <input type="date" name="as_of" class="form-control" value="{{ $filters['as_of'] }}">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Side') }}</label>
                    <select name="type" class="form-select">
                        <option value="all" @selected($filters['type'] === 'all')>{{ __('Both') }}</option>
                        <option value="receivables" @selected($filters['type'] === 'receivables')>{{ __('Receivables') }}</option>
                        <option value="payables" @selected($filters['type'] === 'payables')>{{ __('Payables') }}</option>
                    </select>
                </div>
                <div class="col-12 col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="bx bx-search me-1"></i> {{ __('Search') }}</button>
                </div>
            </div>
        </form>
    </div>
</div>

@php $labels = \Modules\Accounting\Services\ManagementReportsService::bucketLabels(); @endphp

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card"><div class="card-body">
            <span class="text-muted small d-block mb-1">{{ __('Total Receivables') }}</span>
            <h5 class="mb-0 text-primary">{{ number_format($receivables['total'], 3) }}</h5>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card"><div class="card-body">
            <span class="text-muted small d-block mb-1">{{ __('Overdue Receivables') }}</span>
            <h5 class="mb-0 text-danger">{{ number_format($receivables['overdue'], 3) }}</h5>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card"><div class="card-body">
            <span class="text-muted small d-block mb-1">{{ __('Total Payables') }}</span>
            <h5 class="mb-0 text-warning">{{ number_format($payables['total'], 3) }}</h5>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card"><div class="card-body">
            <span class="text-muted small d-block mb-1">{{ __('Overdue Payables') }}</span>
            <h5 class="mb-0 text-danger">{{ number_format($payables['overdue'], 3) }}</h5>
        </div></div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0">{{ __('Receivables by account') }}</h5></div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead>
                <tr>
                    <th>{{ __('Code') }}</th>
                    <th>{{ __('Account') }}</th>
                    @foreach($labels as $label)<th class="text-end">{{ $label }}</th>@endforeach
                    <th class="text-end">{{ __('Total') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($receivables['accounts'] as $row)
                    <tr>
                        <td class="font-monospace small">{{ $row['party_code'] }}</td>
                        <td>{{ $row['party'] }}</td>
                        @foreach(array_keys($labels) as $key)<td class="text-end">{{ $row[$key] > 0 ? number_format($row[$key], 3) : 'â€”' }}</td>@endforeach
                        <td class="text-end fw-semibold">{{ number_format($row['remaining'], 3) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">{{ __('No open receivables as of this date.') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="fw-bold">
                    <td colspan="2">{{ __('Total') }}</td>
                    @foreach(array_keys($labels) as $key)<td class="text-end">{{ number_format($receivables['buckets'][$key], 3) }}</td>@endforeach
                    <td class="text-end">{{ number_format($receivables['total'], 3) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0">{{ __('Payables by supplier') }}</h5></div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead>
                <tr>
                    <th>{{ __('Supplier Code') }}</th>
                    <th>{{ __('Supplier') }}</th>
                    <th class="text-center">{{ __('Invoices') }}</th>
                    @foreach($labels as $label)<th class="text-end">{{ $label }}</th>@endforeach
                    <th class="text-end">{{ __('Total') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payables['suppliers'] as $row)
                    <tr>
                        <td class="font-monospace small">{{ $row['party_code'] }}</td>
                        <td>{{ $row['party'] }}</td>
                        <td class="text-center">{{ $row['invoices'] }}</td>
                        @foreach(array_keys($labels) as $key)<td class="text-end">{{ $row[$key] > 0 ? number_format($row[$key], 3) : 'â€”' }}</td>@endforeach
                        <td class="text-end fw-semibold">{{ number_format($row['remaining'], 3) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">{{ __('No open payables as of this date.') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="fw-bold">
                    <td colspan="3">{{ __('Total') }}</td>
                    @foreach(array_keys($labels) as $key)<td class="text-end">{{ number_format($payables['buckets'][$key], 3) }}</td>@endforeach
                    <td class="text-end">{{ number_format($payables['total'], 3) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0">{{ __('Reconciliation with the ledger') }}</h5></div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <tbody>
                <tr><td>{{ __('Receivables aged above') }}</td><td class="text-end">{{ number_format($reconciliation['receivable_documents'], 3) }}</td></tr>
                <tr><td>{{ __('Receivables account balance in the ledger') }}</td><td class="text-end">{{ number_format($reconciliation['receivable_ledger'], 3) }}</td></tr>
                <tr class="table-warning"><td>{{ __('Difference') }}</td><td class="text-end fw-bold">{{ number_format($reconciliation['receivable_ledger'] - $reconciliation['receivable_documents'], 3) }}</td></tr>
                <tr><td>{{ __('Payables aged above') }}</td><td class="text-end">{{ number_format($reconciliation['payable_documents'], 3) }}</td></tr>
                <tr><td>{{ __('Payables account balance in the ledger') }}</td><td class="text-end">{{ number_format($reconciliation['payable_ledger'], 3) }}</td></tr>
                <tr class="table-warning"><td>{{ __('Difference') }}</td><td class="text-end fw-bold">{{ number_format($reconciliation['payable_ledger'] - $reconciliation['payable_documents'], 3) }}</td></tr>
            </tbody>
        </table>
    </div>
</div>
@endsection
