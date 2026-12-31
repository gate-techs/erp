@extends('layouts/contentNavbarLayout')

@section('title', __('Student overdue fees') . ' - ' . config('variables.templateName'))

@section('content')
<x-accounting::report-drill />
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-time-five text-primary font-24"></i>
            <span>{{ __('Student overdue fees') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.reports.trial-balance') }}">{{ __('Reports') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Student overdue fees') }}</li>
            </ol>
        </nav>
    </div>
    <div class="text-end">
        <div class="small text-muted">{{ __('As of') }}</div>
        <div class="fw-bold">{{ $as_of }}</div>
    </div>
</div>

@include('accounting::reports.students._filters', ['report' => 'students-overdue', 'withoutPeriod' => true])

<div class="alert alert-info d-flex align-items-start mb-4" role="alert">
    <i class="icon-base bx bx-info-circle me-2 font-20"></i>
    <div class="small">{{ __('The books hold no due date per installment, so the days late count from the date the fee was entered. A student who pays by installments can appear here before the next one is due.') }}</div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-md-3">
        <div class="card shadow-sm border-0 h-100"><div class="card-body">
            <div class="text-muted small">{{ __('Total overdue') }}</div>
            <div class="h5 mb-0 text-danger">{{ number_format($total, 3) }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-3">
        <div class="card shadow-sm border-0 h-100"><div class="card-body">
            <div class="text-muted small">{{ __('Students') }}</div>
            <div class="h5 mb-0">{{ number_format($students_count) }}</div>
        </div></div>
    </div>
    @foreach(['0-30' => '1-30', '31-60' => '31-60', '61-90' => '61-90', 'over90' => '+90'] as $key => $label)
        <div class="col-12 col-md-3">
            <div class="card shadow-sm border-0 h-100"><div class="card-body">
                <div class="text-muted small">{{ __('Days late') }} {{ $label }}</div>
                <div class="h6 mb-0">{{ number_format($buckets[$key], 3) }}</div>
            </div></div>
        </div>
    @endforeach
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-transparent border-bottom py-3">
        <h6 class="fw-bold mb-0">{{ __('Overdue by student') }}</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th>{{ __('Student code') }}</th>
                    <th>{{ __('Student') }}</th>
                    <th>{{ __('Parent') }}</th>
                    <th>{{ __('Cost Center') }}</th>
                    <th class="text-end">{{ __('Documents') }}</th>
                    <th>{{ __('Oldest entry date') }}</th>
                    <th class="text-end">{{ __('Max days late') }}</th>
                    <th class="text-end">{{ __('Amount') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($students as $row)
                    <tr>
                        <td class="text-nowrap">{{ $row['code'] ?: '—' }}</td>
                        <td>{{ $row['student'] }}</td>
                        <td class="text-muted">{{ $row['parent'] }}</td>
                        <td class="text-muted">{{ $row['cost_center'] }}</td>
                        <td class="text-end">{{ $row['documents'] }}</td>
                        <td>{{ $row['oldest_date'] }}</td>
                        <td class="text-end">{{ $row['max_days'] }}</td>
                        <td class="text-end fw-semibold" data-drill="{{ \Modules\Accounting\Support\LedgerLink::statement(['party' => $row['party']]) }}">{{ number_format($row['amount'], 3) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">{{ __('No overdue fees as of this date.') }}</td></tr>
                @endforelse
            </tbody>
            @if(count($students))
                <tfoot class="table-light">
                    <tr class="fw-bold">
                        <td colspan="7">{{ __('Total') }}</td>
                        <td class="text-end">{{ number_format($total, 3) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-header bg-transparent border-bottom py-3">
        <h6 class="fw-bold mb-0">{{ __('Overdue documents') }}</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th>{{ __('Student code') }}</th>
                    <th>{{ __('Student') }}</th>
                    <th>{{ __('Fee') }}</th>
                    <th>{{ __('Document') }}</th>
                    <th>{{ __('Entry Date') }}</th>
                    <th class="text-end">{{ __('Days late') }}</th>
                    <th class="text-end">{{ __('Amount') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($documents as $row)
                    <tr>
                        <td class="text-nowrap">{{ $row['code'] ?: '—' }}</td>
                        <td>{{ $row['student'] }}</td>
                        <td>{{ $row['fee_name'] }}</td>
                        <td class="text-muted">{{ $row['document'] }}</td>
                        <td>{{ $row['due_date'] }}</td>
                        <td class="text-end">{{ $row['days'] }}</td>
                        <td class="text-end" data-drill="{{ \Modules\Accounting\Support\LedgerLink::statement(['party' => $row['party'], 'search' => $row['document'], 'fiscal_year_id' => 'all', 'from_date' => $row['due_date']]) }}">{{ number_format($row['amount'], 3) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">{{ __('Nothing to show.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
