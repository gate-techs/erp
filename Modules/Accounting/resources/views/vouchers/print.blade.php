@extends('settings::layouts.printable')

@php
    $isReceipt = $type->value === 'receipt';
    $facts = array_filter([
        $isReceipt ? __('Received from') : __('Paid to') => $voucher['party'],
        __('Amount in words') => \Modules\Accounting\Support\AmountInWords::of($voucher['amount'], $voucher['currency']),
        __('Cash / bank account') => $voucher['money_account'],
        __('Reference') => $voucher['reference'],
        __('Cost Center') => $voucher['cost_center'],
        __('Notes') => $voucher['notes'],
    ]);
    $signatures = $isReceipt
        ? [__('Paid by'), __('Cashier'), __('Accountant')]
        : [__('Received by'), __('Accountant'), __('Finance manager')];
    $marks = ['draft' => __('Draft'), 'reversed' => __('Reversed')];
@endphp

@section('title', $type->label() . ' ' . $voucher['number'])
@section('report_title', $type->label())
@section('report_meta')
    {{ $entry->entity?->name }}
@endsection

@push('styles')
<style>
    .vch-top { display: flex; align-items: stretch; justify-content: space-between; gap: 16px; margin-bottom: 14px; }
    .vch-top > div { font-size: 12px; line-height: 1.9; }
    .vch-box { border: 2px solid #0b284e; border-radius: 6px; padding: 6px 22px; text-align: center; font-size: 20px !important; font-weight: 800; color: #0b284e; }
    .vch-facts { width: 100%; border-collapse: collapse; font-size: 12px; margin-bottom: 14px; }
    .vch-facts th { width: 130px; text-align: start; color: #64748b; font-weight: 600; padding: 6px 0; vertical-align: top; }
    .vch-facts td { border-bottom: 1px dotted #94a3b8; font-weight: 700; padding: 6px 4px; white-space: pre-line; overflow-wrap: anywhere; }
    .vch-mark { display: inline-block; border: 1px solid #b91c1c; color: #b91c1c; border-radius: 4px; padding: 0 10px; font-weight: 700; }
    .vch-signatures { display: flex; gap: 24px; margin-top: 46px; }
    .vch-signatures div { flex: 1; text-align: center; border-top: 1px dashed #64748b; padding-top: 6px; font-size: 11.5px; font-weight: 700; }
    /* The voucher has its own signatures */
    .signatures-grid { display: none; }
</style>
@endpush

@section('content')
    <div class="vch-top">
        <div>
            <div>{{ __('Voucher number') }}: <strong dir="ltr">{{ $voucher['number'] }}</strong></div>
            <div>{{ __('Date') }}: <strong dir="ltr">{{ $voucher['date'] }}</strong></div>
            @isset($marks[$voucher['status']])<span class="vch-mark">{{ $marks[$voucher['status']] }}</span>@endisset
        </div>
        <div class="vch-box"><span dir="ltr">{{ number_format($voucher['amount'], 3) }}</span> {{ $voucher['currency'] }}</div>
    </div>

    <table class="vch-facts">
        @foreach($facts as $label => $value)
            <tr><th>{{ $label }}</th><td>{{ $value }}</td></tr>
        @endforeach
    </table>

    <table class="report-table">
        <thead><tr><th>{{ __('Paid for') }}</th><th>{{ __('Document') }}</th><th class="text-end" style="width: 120px;">{{ __('Amount') }}</th></tr></thead>
        <tbody>
            @foreach($voucher['documents'] as $document)
                <tr><td>{{ $document['label'] }}</td><td><span dir="ltr">{{ $document['number'] ?? '—' }}</span></td><td class="text-end"><span dir="ltr">{{ number_format($document['amount'], 3) }}</span></td></tr>
            @endforeach
        </tbody>
    </table>

    <div class="vch-signatures">
        @foreach($signatures as $signature)<div>{{ $signature }}</div>@endforeach
    </div>
@endsection
