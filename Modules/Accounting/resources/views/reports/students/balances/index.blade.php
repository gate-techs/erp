@extends('layouts/contentNavbarLayout')

@section('title', __('Student and parent balances') . ' - ' . config('variables.templateName'))

@section('content')
<x-accounting::report-drill />
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-wallet text-primary font-24"></i>
            <span>{{ __('Student and parent balances') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.reports.trial-balance') }}">{{ __('Reports') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Student and parent balances') }}</li>
            </ol>
        </nav>
    </div>
</div>

@include('accounting::reports.students._filters', ['report' => 'students-balances', 'withoutPeriod' => true])

<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100"><div class="card-body">
            <div class="text-muted small">{{ __('Fees charged') }}</div>
            <div class="h5 mb-0">{{ number_format($expected_total, 3) }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100"><div class="card-body">
            <div class="text-muted small">{{ __('Paid and settled') }}</div>
            <div class="h5 mb-0 text-success">{{ number_format($paid_total, 3) }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100"><div class="card-body">
            <div class="text-muted small">{{ __('Remaining') }}</div>
            <div class="h5 mb-0 text-danger">{{ number_format($remaining_total, 3) }}</div>
        </div></div>
    </div>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-transparent border-bottom py-3">
        <h6 class="fw-bold mb-0">{{ __('Balances per student') }}</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th>{{ __('Student code') }}</th>
                    <th>{{ __('Student') }}</th>
                    <th>{{ __('Parent') }}</th>
                    <th>{{ __('Cost Center') }}</th>
                    <th class="text-end">{{ __('Fees charged') }}</th>
                    <th class="text-end">{{ __('Paid and settled') }}</th>
                    <th class="text-end">{{ __('Remaining') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($students as $row)
                    <tr data-drill="{{ \Modules\Accounting\Support\LedgerLink::statement(['party' => $row['party']]) }}">
                        <td class="text-nowrap">{{ $row['code'] ?: '—' }}</td>
                        <td>{{ $row['student'] }}</td>
                        <td class="text-muted">{{ $row['parent'] }}</td>
                        <td class="text-muted">{{ $row['cost_center'] }}</td>
                        <td class="text-end">{{ number_format($row['expected'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['paid'], 3) }}</td>
                        <td class="text-end fw-semibold {{ $row['remaining'] > 0 ? 'text-danger' : 'text-success' }}">{{ number_format($row['remaining'], 3) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">{{ __('No student fees found.') }}</td></tr>
                @endforelse
            </tbody>
            @if(count($students))
                <tfoot class="table-light">
                    <tr class="fw-bold">
                        <td colspan="4">{{ __('Total') }}</td>
                        <td class="text-end">{{ number_format($expected_total, 3) }}</td>
                        <td class="text-end">{{ number_format($paid_total, 3) }}</td>
                        <td class="text-end">{{ number_format($remaining_total, 3) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-header bg-transparent border-bottom py-3">
        <h6 class="fw-bold mb-0">{{ __('Balances per parent') }}</h6>
        <small class="text-muted">{{ __('A parent with several children appears once, with the totals of all of them.') }}</small>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th>{{ __('Parent') }}</th>
                    <th class="text-end">{{ __('Students') }}</th>
                    <th class="text-end">{{ __('Fees charged') }}</th>
                    <th class="text-end">{{ __('Paid and settled') }}</th>
                    <th class="text-end">{{ __('Remaining') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($parents as $row)
                    <tr>
                        <td>{{ $row['parent'] }}</td>
                        <td class="text-end">{{ $row['students'] }}</td>
                        <td class="text-end">{{ number_format($row['expected'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['paid'], 3) }}</td>
                        <td class="text-end fw-semibold {{ $row['remaining'] > 0 ? 'text-danger' : 'text-success' }}">{{ number_format($row['remaining'], 3) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">{{ __('Nothing to show.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
