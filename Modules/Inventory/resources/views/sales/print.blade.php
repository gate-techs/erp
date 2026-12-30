@extends('settings::layouts.printable')

@php
    $isOld = !$invoice->isDraft() && !$invoice->posted_at;
    $money = fn ($value) => number_format((float) $value, 3);
    $currency = $invoice->entity?->currency ?? 'KWD';
    $marks = ['draft' => __('Draft'), 'cancelled' => __('Cancelled')];
    $details = array_filter([
        __('Customer') => $invoice->customer_name,
        __('Date') => $invoice->invoice_date->toDateString(),
        __('Cost Center') => $invoice->costCenter?->name,
        __('Status') => $marks[$invoice->status] ?? null,
    ]);
    $columns = $isOld ? 2 : 4;
@endphp

@section('title', __('Sales Invoice') . ' ' . $invoice->invoice_number)
@section('report_title', __('Sales Invoice') . ' - ' . $invoice->invoice_number)
@section('report_meta')
    {{ $invoice->entity?->name }}
@endsection

@push('styles')
<style>
    .sale-details { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 24px; font-size: 12px; margin-bottom: 12px; }
    .sale-details div { display: flex; gap: 8px; border-bottom: 1px dotted #cbd5e1; padding: 4px 0; }
    .sale-details span { color: #64748b; min-width: 80px; }
    .report-table tr { break-inside: avoid; }
    .sale-words { font-size: 12px; font-weight: 700; margin-top: 10px; }
</style>
@endpush

@section('content')
    <div class="sale-details">
        @foreach($details as $label => $text)
            <div><span>{{ $label }}</span><strong>{{ $text }}</strong></div>
        @endforeach
    </div>

    <table class="report-table">
        <thead><tr>
            <th class="text-center" style="width: 32px;">#</th>
            <th>{{ __('Item') }}</th>
            @unless($isOld)
                <th class="text-end" style="width: 90px;">{{ __('Quantity') }}</th>
                <th class="text-end" style="width: 90px;">{{ __('Price') }}</th>
            @endunless
            <th class="text-end" style="width: 110px;">{{ __('Total') }}</th>
        </tr></thead>
        <tbody>
            @foreach($invoice->lines as $line)
                <tr>
                    <td class="text-center">{{ $loop->iteration }}</td>
                    <td>{{ $line->title }}</td>
                    @unless($isOld)
                        <td class="text-end"><span dir="ltr">{{ $money($line->quantity) }}</span></td>
                        <td class="text-end"><span dir="ltr">{{ $money($line->unit_price) }}</span></td>
                    @endunless
                    <td class="text-end"><span dir="ltr">{{ $money($line->line_total) }}</span></td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr><td colspan="{{ $columns }}"><strong>{{ __('Total') }} ({{ $currency }})</strong></td><td class="text-end"><strong dir="ltr">{{ $money($invoice->total_amount) }}</strong></td></tr>
            @if($invoice->status === 'posted' && $invoice->total_amount > 0)
                <tr><td colspan="{{ $columns }}">{{ __('Paid Amount') }}</td><td class="text-end"><span dir="ltr">{{ $money($invoice->paid_amount) }}</span></td></tr>
                <tr><td colspan="{{ $columns }}">{{ __('Remaining') }}</td><td class="text-end"><span dir="ltr">{{ $money(max(0, $invoice->total_amount - $invoice->paid_amount)) }}</span></td></tr>
            @endif
        </tfoot>
    </table>

    @if($invoice->total_amount > 0)
        <p class="sale-words">{{ \Modules\Accounting\Support\AmountInWords::of($invoice->total_amount, $currency) }}</p>
    @endif
    @if($invoice->notes)
        <p style="font-size: 12px;">{{ __('Notes') }}: {{ $invoice->notes }}</p>
    @endif
@endsection
