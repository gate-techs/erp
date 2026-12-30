{{-- Loaded on its own when a filter changes (see report-live.js). --}}
@php
    $cards = [
        [__('Total sales'), $totals['sales'], 'primary', __(':count invoices', ['count' => number_format($totals['count'])])],
        [__('Collected'), $totals['paid'], 'success', null],
        [__('Remaining on customers'), $totals['left'], $totals['left'] > 0 ? 'danger' : 'success', null],
        [__('Drafts waiting for review'), $totals['drafts_amount'], 'warning', __(':count invoices', ['count' => number_format($totals['drafts'])])],
    ];
@endphp

<template data-live-search-result>@include('accounting::reports._search-result', ['result' => $filters['search'] !== '' ? ['count' => $rows->total(), 'is_truncated' => false] : null])</template>

<div class="row g-3 mb-4">
    @foreach($cards as [$label, $amount, $color, $note])
        <div class="col-6 col-xl-3">
            <div class="card shadow-sm border-0 h-100"><div class="card-body py-3">
                <div class="text-muted small mb-1">{{ $label }}</div>
                <div class="h4 fw-bold mb-0 text-{{ $color }} sale-amount"><span dir="ltr">{{ number_format($amount, 3) }}</span></div>
                @if($note)<div class="small text-muted">{{ $note }}</div>@endif
            </div></div>
        </div>
    @endforeach
</div>

<div class="card shadow-sm border-0">
    <div class="table-responsive" data-live-scroll>
        <table class="table table-hover align-middle w-100 text-nowrap mb-0">
            <thead>
                <tr>
                    <th>{{ __('Invoice Number') }}</th>
                    <th>{{ __('Date') }}</th>
                    <th>{{ __('Customer') }}</th>
                    <th>{{ __('Item / income account') }}</th>
                    <th>{{ __('Cost Center') }}</th>
                    <th class="text-end">{{ __('Total') }}</th>
                    <th class="text-end">{{ __('Paid Amount') }}</th>
                    <th class="text-end">{{ __('Remaining') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th class="text-center">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $invoice)
                    @php
                        $titles = $invoice->lines->pluck('title')->unique()->implode('، ');
                        $isPosted = $invoice->status === 'posted';
                        $rest = max(0, round($invoice->total_amount - $invoice->paid_amount, 3));
                    @endphp
                    <tr>
                        <td><span dir="ltr"><a href="{{ route('inventory.sales.show', $invoice->id) }}" class="fw-semibold">{{ $invoice->invoice_number }}</a></span></td>
                        <td><span dir="ltr">{{ $invoice->invoice_date->toDateString() }}</span></td>
                        <td><div class="text-truncate sale-text" title="{{ $invoice->customer_name }}">{{ $invoice->customer_name }}</div></td>
                        <td><div class="text-truncate sale-text" title="{{ $titles }}">{{ $titles ?: '—' }}</div></td>
                        <td>{{ $invoice->costCenter?->name ?? '—' }}</td>
                        <td class="text-end fw-semibold sale-amount"><span dir="ltr">{{ number_format($invoice->total_amount, 3) }}</span></td>
                        <td class="text-end sale-amount"><span dir="ltr">{{ $isPosted ? number_format($invoice->paid_amount, 3) : '—' }}</span></td>
                        <td class="text-end sale-amount {{ $isPosted && $rest > 0 ? 'text-danger fw-semibold' : '' }}"><span dir="ltr">{{ $isPosted ? number_format($rest, 3) : '—' }}</span></td>
                        <td>@include('inventory::sales._status')</td>
                        <td class="text-center">
                            <a href="{{ route('inventory.sales.show', $invoice->id) }}" class="btn btn-sm btn-icon btn-label-secondary" title="{{ __('Details') }}" aria-label="{{ __('Details') }}"><i class="bx bx-show"></i></a>
                            <a href="{{ route('inventory.sales.print', $invoice->id) }}" target="_blank" class="btn btn-sm btn-icon btn-label-primary" title="{{ __('Print') }}" aria-label="{{ __('Print') }}"><i class="bx bx-printer"></i></a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center py-5 text-muted">{{ __('No invoices match the filters.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($rows->hasPages())
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-4 py-3 border-top">
            <span class="text-muted small">{{ __('Showing :from to :to of :total entries', ['from' => $rows->firstItem(), 'to' => $rows->lastItem(), 'total' => number_format($rows->total())]) }}</span>
            {{ $rows->onEachSide(1)->links() }}
        </div>
    @endif
</div>
