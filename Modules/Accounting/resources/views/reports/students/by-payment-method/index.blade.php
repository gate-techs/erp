@extends('layouts/contentNavbarLayout')

@section('title', __('Collections by payment method') . ' - ' . config('variables.templateName'))

@section('content')
<x-accounting::report-drill />
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-credit-card text-primary font-24"></i>
            <span>{{ __('Collections by payment method') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.reports.trial-balance') }}">{{ __('Reports') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Collections by payment method') }}</li>
            </ol>
        </nav>
    </div>
    <div class="text-end">
        <div class="small text-muted">{{ __('Total') }}</div>
        <div class="fw-bold">{{ number_format($total, 3) }}</div>
    </div>
</div>

@include('accounting::reports.students._filters', ['report' => 'students-by-payment-method'])

<div class="card shadow-sm border-0">
    <div class="card-header bg-transparent border-bottom py-3">
        <h6 class="fw-bold mb-0">{{ __('Collections by payment method') }}</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th>{{ __('Payment method') }}</th>
                    <th class="text-end">{{ __('Payments') }}</th>
                    <th class="text-end">{{ __('Amount') }}</th>
                    <th class="text-end">{{ __('Share') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($methods as $row)
                    <tr data-drill="{{ \Modules\Accounting\Support\LedgerLink::statement(['account_id' => $row['account_id']]) }}">
                        <td>{{ $row['method'] }}</td>
                        <td class="text-end">{{ $row['count'] }}</td>
                        <td class="text-end fw-semibold">{{ number_format($row['amount'], 3) }}</td>
                        <td class="text-end text-muted">{{ $total > 0 ? number_format(($row['amount'] / $total) * 100, 1) . '%' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-4">{{ __('No collections in this period.') }}</td></tr>
                @endforelse
            </tbody>
            @if(count($methods))
                <tfoot class="table-light">
                    <tr class="fw-bold">
                        <td>{{ __('Total') }}</td>
                        <td class="text-end">{{ $payments_count }}</td>
                        <td class="text-end">{{ number_format($total, 3) }}</td>
                        <td class="text-end">100%</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>

@if(count($settlements))
    <div class="card shadow-sm border-0 mt-4">
        <div class="card-header bg-transparent border-bottom py-3">
            <h6 class="fw-bold mb-0">{{ __('Settled without money') }}</h6>
            <small class="text-muted">{{ __('Fee refunds, discounts and settlements that lowered the students\' balances. They are not collections.') }}</small>
        </div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('Account') }}</th>
                        <th class="text-end">{{ __('Entries') }}</th>
                        <th class="text-end">{{ __('Amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($settlements as $row)
                        <tr data-drill="{{ \Modules\Accounting\Support\LedgerLink::statement(['account_id' => $row['account_id']]) }}">
                            <td>{{ $row['method'] }}</td>
                            <td class="text-end">{{ $row['count'] }}</td>
                            <td class="text-end fw-semibold">{{ number_format($row['amount'], 3) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="table-light">
                    <tr class="fw-bold">
                        <td>{{ __('Total') }}</td>
                        <td class="text-end">{{ $settlements_count }}</td>
                        <td class="text-end">{{ number_format($settlements_total, 3) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
@endif
@endsection
