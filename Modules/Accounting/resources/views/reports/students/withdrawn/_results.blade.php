{{-- Loaded on its own when a filter changes (see report-live.js). --}}
@php
    use Modules\Accounting\Services\RegistrationFormsReportService as Report;

    $badges = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'secondary'];
    $textColumns = 8;
    $details = ['id', 'student', 'student_code', 'civil_id', 'branch', 'stage', 'request_date', 'withdrawal_date', 'reason', 'guardian',
        'parental_financial_obligations', 'management_report', 'finance_note', 'rejection_reason', 'status_name', 'reviewed_by', 'reviewed_at', 'is_open'];
    $cards = [
        [__('Students withdrawn'), number_format($summary['students']), 'primary'],
        [__('Due after the withdrawal'), number_format($totals['net'], 3), 'info'],
        [__('Amount paid'), number_format($totals['paid'], 3), 'success'],
        [__('Remaining'), number_format($totals['remaining'], 3), 'danger'],
    ];
@endphp

<template data-live-search-result>@include('accounting::reports._search-result', ['result' => $filters['search'] !== '' ? ['count' => $summary['requests'], 'is_truncated' => false] : null])</template>

@if($summary['pending'] > 0)
    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2" role="status">
        <span><i class="bx bx-time-five me-1"></i>{{ __('Requests waiting for finance approval: :count', ['count' => number_format($summary['pending'])]) }}</span>
        <a href="{{ route('accounting.reports.students-withdrawn', ['year' => 'all', 'status' => 'pending']) }}" class="btn btn-sm btn-warning">{{ __('Show them') }}</a>
    </div>
@endif

<div class="row g-3 mb-4">
    @foreach($cards as [$label, $value, $color])
        <div class="col-6 col-xl-3">
            <div class="card shadow-sm border-0 h-100"><div class="card-body py-3">
                <div class="text-muted small mb-1">{{ $label }}</div>
                <div class="h4 fw-bold mb-0 text-{{ $color }} wd-amount" dir="ltr">{{ $value }}</div>
            </div></div>
        </div>
    @endforeach
</div>

<div class="card shadow-sm border-0">
    <div class="table-responsive" data-live-scroll>
        <table class="table table-hover align-middle w-100 text-nowrap mb-0" id="withdrawnTable">
            <thead>
                <tr>
                    <th class="text-center" style="width: 48px;">#</th>
                    @foreach($columns as $key => $column)
                        @include('accounting::reports.registration-forms._title', ['key' => $key])
                    @endforeach
                    <th class="text-center">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    @php($request = [...array_intersect_key($row, array_flip($details)), 'owes' => $row['balance'] > 0, ...array_map(fn ($amount) => Report::display($amount, 'money'), array_intersect_key($row, array_flip(['net', 'paid', 'remaining', 'balance'])))])
                    <tr>
                        <td class="text-center text-muted">{{ $rows->firstItem() + $loop->index }}</td>
                        @foreach($columns as $key => [, $type])
                            @if($key === 'status_name')
                                <td><span class="badge bg-label-{{ $badges[$row['status']] ?? 'secondary' }}">{{ $row[$key] }}</span></td>
                            @elseif($type === 'money')
                                <td class="text-end wd-amount {{ in_array($key, ['remaining', 'balance'], true) && $row[$key] > 0 ? 'text-danger fw-semibold' : '' }}" dir="ltr">{{ Report::display($row[$key], $type) }}</td>
                            @else
                                <td @if($type !== 'text') dir="ltr" @endif>{{ Report::display($row[$key], $type) }}</td>
                            @endif
                        @endforeach
                        <td class="text-center">
                            @if($row['is_open'] && auth()->user()->can('accounting.reports.students-withdrawn.review'))
                                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#reviewModal" data-request="{{ json_encode($request) }}">{{ __('Review') }}</button>
                            @else
                                <button type="button" class="btn btn-sm btn-icon btn-label-secondary" data-bs-toggle="modal" data-bs-target="#reviewModal" data-request="{{ json_encode([...$request, 'is_open' => false]) }}" title="{{ __('Details') }}" aria-label="{{ __('Details') }}"><i class="bx bx-show"></i></button>
                                @if($row['status'] === 'approved' && $row['student_id'])
                                    @can('accounting.payment-vouchers.create')
                                        <a href="{{ route('accounting.payment-vouchers.create', ['student_id' => $row['student_id']]) }}" class="btn btn-sm btn-icon btn-label-primary" title="{{ __('Refund with a payment voucher') }}" aria-label="{{ __('Refund with a payment voucher') }}"><i class="bx bx-money-withdraw"></i></a>
                                    @endcan
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($columns) + 2 }}" class="text-center py-5 text-muted">{{ __('No withdrawal requests match the filters.') }}</td></tr>
                @endforelse
            </tbody>
            @if($rows->isNotEmpty())
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="{{ $textColumns }}">{{ __('Total of all pages') }}</td>
                        @foreach($totals as $total)
                            <td class="text-end wd-amount" dir="ltr">{{ number_format($total, 3) }}</td>
                        @endforeach
                        <td colspan="4"></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>

    @if($rows->hasPages())
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-4 py-3 border-top">
            <span class="text-muted small">{{ __('Showing :from to :to of :total entries', ['from' => $rows->firstItem(), 'to' => $rows->lastItem(), 'total' => number_format($rows->total())]) }}</span>
            {{ $rows->onEachSide(1)->links() }}
        </div>
    @endif
</div>
