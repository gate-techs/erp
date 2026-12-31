@extends('layouts/contentNavbarLayout')

@section('title', __('Aging of Receivables and Payables') . ' - ' . config('variables.templateName'))

@section('content')
<x-accounting::report-drill />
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
        <x-accounting::report-print-button route="accounting.reports.aging.print" :templates="$printTemplates" orientation="landscape" />
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('accounting.reports.aging') }}">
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
                    <label class="form-label small fw-semibold">{{ __('As Of Date') }}</label>
                    <input type="date" name="as_of" class="form-control" value="{{ $filters['as_of'] }}">
                </div>
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Side') }}</label>
                    <select name="type" class="select2 form-select">
                        <option value="all" @selected($filters['type'] === 'all')>{{ __('Both') }}</option>
                        <option value="receivables" @selected($filters['type'] === 'receivables')>{{ __('Receivables') }}</option>
                        <option value="payables" @selected($filters['type'] === 'payables')>{{ __('Payables') }}</option>
                    </select>
                </div>

                <x-accounting::report-search submit />
            </div>
        </form>
    </div>
</div>

@php
    $labels = \Modules\Accounting\Services\AgingService::columnLabels();
    $sides = array_filter([
        'receivables' => $receivables,
        'payables' => $payables,
    ]);
    $titles = [
        'receivables' => [__('Receivables'), __('Overdue Receivables'), __('Receivables by customer'), __('No open receivables as of this date.')],
        'payables' => [__('Payables'), __('Overdue Payables'), __('Payables by supplier'), __('No open payables as of this date.')],
    ];
    $amount = fn (float $value) => abs($value) < 0.0005 ? '—' : number_format($value, 3);
@endphp

<div class="row g-3 mb-4">
    @foreach($sides as $name => $side)
        <div class="col-6 col-md-3">
            <div class="card"><div class="card-body">
                <span class="text-muted small d-block mb-1">{{ $titles[$name][0] }}</span>
                <h5 class="mb-0 text-primary" dir="ltr">{{ number_format($side['total'], 3) }}</h5>
            </div></div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card"><div class="card-body">
                <span class="text-muted small d-block mb-1">{{ $titles[$name][1] }}</span>
                <h5 class="mb-0 text-danger" dir="ltr">{{ number_format($side['overdue'], 3) }}</h5>
            </div></div>
        </div>
    @endforeach
</div>

@foreach($sides as $name => $side)
    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0">{{ $titles[$name][2] }}</h5></div>
        <div class="table-responsive" style="max-height: 65vh;">
            <table class="table table-sm mb-0">
                <thead class="sticky-top bg-body">
                    <tr>
                        <th>{{ $name === 'payables' ? __('Supplier Code') : __('Type') }}</th>
                        <th>{{ $name === 'payables' ? __('Supplier') : __('Party') }}</th>
                        @foreach($labels as $label)<th class="text-end">{{ $label }}</th>@endforeach
                        <th class="text-end">{{ __('Total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($side['parties'] as $row)
                        <tr data-drill="{{ $row['key'] ? \Modules\Accounting\Support\LedgerLink::statement(['party' => $row['key'], 'account_id' => $side['main_account_id']]) : '' }}">
                            <td class="small">{{ $name === 'payables' ? $row['party_code'] : $row['party_type'] }}</td>
                            <td>{{ $row['party'] }}</td>
                            @foreach(array_keys($labels) as $key)<td class="text-end"><span dir="ltr">{{ $amount($row[$key]) }}</span></td>@endforeach
                            <td class="text-end fw-semibold"><span dir="ltr">{{ number_format($row['balance'], 3) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($labels) + 3 }}" class="text-center text-muted py-4">{{ $titles[$name][3] }}</td></tr>
                    @endforelse
                </tbody>
                <tfoot class="bg-body" style="position: sticky; bottom: 0;">
                    <tr class="fw-bold">
                        <td colspan="2">{{ __('Total') }}</td>
                        @foreach([...array_keys($labels), 'balance'] as $key)<td class="text-end"><span dir="ltr">{{ number_format($side['totals'][$key], 3) }}</span></td>@endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
@endforeach

<div class="card">
    <div class="card-header"><h5 class="mb-0">{{ __('Reconciliation with the ledger') }}</h5></div>
    <div class="table-responsive">
        <table class="table table-sm mb-0" data-search-skip>
            <tbody>
                @foreach($sides as $name => $side)
                    <tr class="fw-bold"><td>{{ $titles[$name][0] }}</td><td class="text-end"><span dir="ltr">{{ number_format($side['total'], 3) }}</span></td></tr>
                    @foreach($side['accounts'] as $account)
                        <tr data-drill="{{ \Modules\Accounting\Support\LedgerLink::statement(['account_id' => $account->id]) }}">
                            <td class="ps-5">{{ $account->code }} — {{ $account->name }}</td>
                            <td class="text-end"><span dir="ltr">{{ number_format($account->balance, 3) }}</span></td>
                        </tr>
                    @endforeach
                    <tr class="{{ abs($side['difference']) < 0.0005 ? 'table-success' : 'table-warning' }}">
                        <td>{{ __('Difference') }}</td>
                        <td class="text-end fw-bold"><span dir="ltr">{{ number_format($side['difference'], 3) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
