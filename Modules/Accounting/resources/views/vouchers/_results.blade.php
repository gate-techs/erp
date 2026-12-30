{{-- Loaded on its own when a filter changes (see report-live.js). --}}
@php
    $isReceipt = $type->value === 'receipt';
    $cards = [
        [$isReceipt ? __('Money received') : __('Money paid'), $totals['money'], $isReceipt ? 'success' : 'danger'],
        [__('Settlements without money'), $totals['settlements'], 'info'],
        [__('Drafts waiting for review'), $totals['drafts'], 'warning'],
    ];
@endphp

<template data-live-search-result>@include('accounting::reports._search-result', ['result' => $filters['search'] !== '' ? ['count' => $rows->total(), 'is_truncated' => false] : null])</template>

<div class="row g-3 mb-4">
    @foreach($cards as [$label, $total, $color])
        <div class="col-12 col-md-4">
            <div class="card shadow-sm border-0 h-100"><div class="card-body py-3">
                <div class="text-muted small mb-1">{{ $label }}</div>
                <div class="h4 fw-bold mb-0 text-{{ $color }} vch-amount"><span dir="ltr">{{ number_format($total['amount'], 3) }}</span></div>
                <div class="small text-muted">{{ __(':count vouchers', ['count' => number_format($total['count'])]) }}</div>
            </div></div>
        </div>
    @endforeach
</div>

<div class="card shadow-sm border-0">
    <div class="table-responsive" data-live-scroll>
        <table class="table table-hover align-middle w-100 text-nowrap mb-0">
            <thead>
                <tr>
                    <th>{{ __('Voucher number') }}</th>
                    <th>{{ __('Date') }}</th>
                    <th>{{ $isReceipt ? __('Received from') : __('Paid to') }}</th>
                    <th>{{ __('Paid for') }}</th>
                    <th>{{ __('Cost Center') }}</th>
                    <th>{{ __('Cash / bank account') }}</th>
                    <th>{{ __('Reference') }}</th>
                    <th class="text-end">{{ __('Amount') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th class="text-center">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $voucher)
                    <tr>
                        <td><span dir="ltr"><a href="{{ route("{$type->screen()}.show", $voucher['id']) }}" class="fw-semibold">{{ $voucher['number'] }}</a></span></td>
                        <td><span dir="ltr">{{ $voucher['date'] }}</span></td>
                        <td><div class="text-truncate vch-text" title="{{ $voucher['party'] }}">{{ $voucher['party'] }}</div><small class="text-muted">{{ $voucher['party_type'] }}</small></td>
                        <td><div class="text-truncate vch-text" title="{{ $voucher['purpose'] }}">{{ $voucher['purpose'] ?: '—' }}</div></td>
                        <td>{{ $voucher['cost_center'] ?? '—' }}</td>
                        <td><div class="text-truncate vch-text" title="{{ $voucher['money_account'] }}">{{ $voucher['money_account'] ?? '—' }}</div></td>
                        <td><span dir="ltr">{{ $voucher['reference'] ?? '—' }}</span></td>
                        <td class="text-end fw-semibold vch-amount"><span dir="ltr">{{ number_format($voucher['amount'], 3) }}</span></td>
                        <td>@include('accounting::vouchers._status')</td>
                        <td class="text-center">
                            <a href="{{ route("{$type->screen()}.show", $voucher['id']) }}" class="btn btn-sm btn-icon btn-label-secondary" title="{{ __('Details') }}" aria-label="{{ __('Details') }}"><i class="bx bx-show"></i></a>
                            <a href="{{ route("{$type->screen()}.print", $voucher['id']) }}" target="_blank" class="btn btn-sm btn-icon btn-label-primary" title="{{ __('Print') }}" aria-label="{{ __('Print') }}"><i class="bx bx-printer"></i></a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center py-5 text-muted">{{ __('No vouchers match the filters.') }}</td></tr>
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
