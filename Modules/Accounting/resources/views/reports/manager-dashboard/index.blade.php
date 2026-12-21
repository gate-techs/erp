@extends('layouts/contentNavbarLayout')

@section('title', __('Manager Dashboard') . ' - ' . config('variables.templateName'))

@section('content')
@php
    // negative amounts print in parentheses so RTL does not push the minus to the wrong side
    $money = function ($value) {
        $value = (float) $value;
        return $value < 0 ? '(' . number_format(abs($value), 2) . ')' : number_format($value, 2);
    };
@endphp
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('Manager Dashboard') }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Manager Dashboard') }}</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex align-items-center gap-2">
        @can('accounting.reports.export')
            <a href="{{ route('accounting.reports.manager-dashboard.export', request()->all()) }}" class="btn btn-label-success">
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
        @endcan
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('accounting.reports.manager-dashboard') }}">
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
                <div class="col-12 col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="bx bx-search me-1"></i> {{ __('Search') }}</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    @php
        $cards = [
            ['label' => __('Cash and banks'), 'value' => $cash['total'], 'class' => 'primary', 'icon' => 'bx-wallet'],
            ['label' => __('Receivables'), 'value' => $receivables, 'class' => 'info', 'icon' => 'bx-receipt'],
            ['label' => __('Payables'), 'value' => $payables, 'class' => 'warning', 'icon' => 'bx-credit-card'],
            ['label' => __('Expenses this month'), 'value' => $month['expenses'], 'class' => 'danger', 'icon' => 'bx-trending-down'],
            ['label' => __('Revenue this month'), 'value' => $month['revenue'], 'class' => 'success', 'icon' => 'bx-trending-up'],
            ['label' => __('Net this month'), 'value' => $month['net'], 'class' => $month['net'] >= 0 ? 'success' : 'danger', 'icon' => 'bx-calculator'],
        ];
    @endphp
    @foreach($cards as $card)
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted small">{{ $card['label'] }}</span>
                        <i class="bx {{ $card['icon'] }} text-{{ $card['class'] }}"></i>
                    </div>
                    <h5 class="mb-0 text-{{ $card['class'] }}">{{ $money($card['value']) }}</h5>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">{{ __('Cash and banks') }}</h5></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>{{ __('Account') }}</th><th>{{ __('Type') }}</th><th>{{ __('Account Code') }}</th><th class="text-end">{{ __('Balance') }}</th></tr></thead>
                    <tbody>
                        @forelse($cash['rows'] as $row)
                            <tr>
                                <td>{{ $row['name'] }}</td>
                                <td>{{ $row['type'] === 'cash' ? __('Cash') : __('Bank') }}</td>
                                <td class="font-monospace small">{{ $row['account_code'] ?: '—' }}</td>
                                <td class="text-end">{{ $money($row['balance']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-4">{{ __('No cash or bank accounts yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="fw-bold"><td colspan="3">{{ __('Total') }}</td><td class="text-end">{{ $money($cash['total']) }}</td></tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">{{ __('Top expense accounts this month') }} ({{ $month_label }})</h5></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>{{ __('Account Code') }}</th><th>{{ __('Account') }}</th><th class="text-end">{{ __('Amount') }}</th></tr></thead>
                    <tbody>
                        @forelse($top_expenses as $row)
                            <tr>
                                <td class="font-monospace small">{{ $row['code'] }}</td>
                                <td>{{ $row['name'] }}</td>
                                <td class="text-end">{{ number_format($row['amount'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-4">{{ __('No expenses recorded this month.') }}</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="fw-bold"><td colspan="2">{{ __('Total') }}</td><td class="text-end">{{ number_format($month['expenses'], 2) }}</td></tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-lg-6">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">{{ __('This year') }}</h5></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <tbody>
                        <tr><td>{{ __('Revenue this year') }}</td><td class="text-end">{{ number_format($year['revenue'], 2) }}</td></tr>
                        <tr><td>{{ __('Expenses this year') }}</td><td class="text-end">{{ number_format($year['expenses'], 2) }}</td></tr>
                        <tr class="fw-bold"><td>{{ __('Net this year') }}</td><td class="text-end">{{ $money($year['net']) }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-6">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">{{ __('Watch list') }}</h5></div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span>{{ __('Overdue payables') }}</span>
                    <span class="fw-semibold text-danger">{{ number_format($overdue_payables['amount'], 2) }} ({{ $overdue_payables['count'] }})</span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span>{{ __('Net this month') }}</span>
                    <span class="fw-semibold {{ $month['net'] >= 0 ? 'text-success' : 'text-danger' }}">{{ $money($month['net']) }}</span>
                </div>
                <a href="{{ route('accounting.reports.aging') }}" class="btn btn-sm btn-label-primary mt-2">
                    <i class="bx bx-hourglass me-1"></i> {{ __('Open the aging report') }}
                </a>
            </div>
        </div>
    </div>
</div>
@include("accounting::partials.data-overview")
@endsection
