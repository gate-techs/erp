@extends('layouts/contentNavbarLayout')

@section('title', __('Collections by fee type') . ' - ' . config('variables.templateName'))

@section('content')
<x-accounting::report-drill />
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-category text-primary font-24"></i>
            <span>{{ __('Collections by fee type') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.reports.trial-balance') }}">{{ __('Reports') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Collections by fee type') }}</li>
            </ol>
        </nav>
    </div>
    <div class="text-end">
        <div class="small text-muted">{{ __('Total') }}</div>
        <div class="fw-bold">{{ number_format($total, 3) }}</div>
    </div>
</div>

@include('accounting::reports.students._filters', ['report' => 'students-collections-by-fee'])
@include('accounting::reports.students._settlements-note')

<div class="row g-3">
    <div class="col-12 col-lg-6">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-transparent border-bottom py-3">
                <h6 class="fw-bold mb-0">{{ __('By fee type') }}</h6>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>{{ __('Fee type') }}</th>
                            <th class="text-end">{{ __('Payments') }}</th>
                            <th class="text-end">{{ __('Amount') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($types as $row)
                            <tr>
                                <td>{{ $row['fee_name'] }}</td>
                                <td class="text-end">{{ $row['count'] }}</td>
                                <td class="text-end fw-semibold">{{ number_format($row['amount'], 3) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-4">{{ __('No collections in this period.') }}</td></tr>
                        @endforelse
                    </tbody>
                    @if(count($types))
                        <tfoot class="table-light">
                            <tr class="fw-bold">
                                <td>{{ __('Total') }}</td>
                                <td class="text-end">{{ $payments_count }}</td>
                                <td class="text-end">{{ number_format($total, 3) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-transparent border-bottom py-3">
                <h6 class="fw-bold mb-0">{{ __('Monthly collections') }}</h6>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr><th>{{ __('Month') }}</th><th class="text-end">{{ __('Amount') }}</th></tr>
                    </thead>
                    <tbody>
                        @forelse($months as $row)
                            <tr><td>{{ $row['month'] }}</td><td class="text-end">{{ number_format($row['amount'], 3) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="text-center text-muted py-4">—</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-transparent border-bottom py-3">
                <h6 class="fw-bold mb-0">{{ __('Daily collections') }}</h6>
            </div>
            <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr><th>{{ __('Date') }}</th><th class="text-end">{{ __('Amount') }}</th></tr>
                    </thead>
                    <tbody>
                        @forelse($days as $row)
                            <tr data-drill="{{ \Modules\Accounting\Support\LedgerLink::ledger(['party_type' => 'student', 'group_by' => 'none', 'from_date' => $row['date'], 'to_date' => $row['date']]) }}"><td>{{ $row['date'] }}</td><td class="text-end">{{ number_format($row['amount'], 3) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="text-center text-muted py-4">—</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
