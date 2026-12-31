@extends('settings::layouts.printable')

@section('title', __('Purchases and Supplier Payables'))
@section('report_title', __('Purchases and Supplier Payables'))
@section('default_orientation', 'landscape')

@push('styles')
<style>
    .pur-table { width: 100%; border-collapse: collapse; font-size: 9px; }
    .pur-table th, .pur-table td { border: 1px solid #d7dce3; padding: 3px 5px; }
    .pur-table thead th { background: #eef2f7; font-size: 9px; font-weight: 700; text-align: center; }
    .pur-table td.num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .pur-table tfoot td { background: #eef2f7; font-weight: 700; font-size: 9.5px; }
    .pur-table tr.overdue td { color: #b91c1c; }
    .sec-title { background:#eef2f7; font-size: 10.5px; font-weight: 700; padding: 5px 8px; margin: 10px 0 4px; }
</style>
@endpush

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('Period:') }}</strong> {{ $filters['from_date'] }} {{ __('to') }} {{ $filters['to_date'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Invoices:') }}</strong> {{ $summary['invoices_count'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Total Purchases:') }}</strong> {{ number_format($summary['total'], 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Paid:') }}</strong> {{ number_format($summary['paid'], 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Remaining:') }}</strong> {{ number_format($summary['remaining'], 3) }}</span>
        <span>•</span>
        @if($filteredCostCenter)
            <span><strong>{{ __('Cost Center') }}:</strong> {{ $filteredCostCenter->name }}</span>
            <span>•</span>
        @endif
        <span><strong>{{ __('Printed At:') }}</strong> {{ $printedAt->format('Y-m-d H:i') }}</span>
    </div>
@endsection

@section('content')
    @include('accounting::reports._printed-search')

    <div class="sec-title">{{ __('Purchase Invoices') }}</div>
    <table class="pur-table">
        <thead>
            <tr>
                <th style="width:84px;">{{ __('Invoice Number') }}</th>
                <th style="width:56px;">{{ __('Supplier Invoice') }}</th>
                <th>{{ __('Supplier') }}</th>
                <th style="width:54px;">{{ __('Invoice Date') }}</th>
                <th style="width:54px;">{{ __('Due Date') }}</th>
                <th style="width:40px;">{{ __('Payment Type') }}</th>
                <th style="width:56px;">{{ __('Subtotal') }}</th>
                <th style="width:48px;">{{ __('Discount') }}</th>
                <th style="width:58px;">{{ __('Total') }}</th>
                <th style="width:56px;">{{ __('Paid') }}</th>
                <th style="width:58px;">{{ __('Remaining') }}</th>
                <th style="width:52px;">{{ __('Payment Status') }}</th>
                <th style="width:60px;">{{ __('Journal Entry') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr class="{{ $row['is_overdue'] ? 'overdue' : '' }}">
                    <td style="text-align:center;white-space:nowrap;">{{ $row['invoice_number'] }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['supplier_invoice_number'] ?: '—' }}</td>
                    <td>{{ $row['supplier'] }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['invoice_date'] }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['due_date'] ?: '—' }}</td>
                    <td style="text-align:center;">{{ $row['payment_type'] === 'cash' ? __('Cash') : __('Credit') }}</td>
                    <td class="num">{{ number_format($row['subtotal'], 3) }}</td>
                    <td class="num">{{ number_format($row['discount'], 3) }}</td>
                    <td class="num">{{ number_format($row['total'], 3) }}</td>
                    <td class="num">{{ number_format($row['paid'], 3) }}</td>
                    <td class="num">{{ number_format($row['remaining'], 3) }}</td>
                    <td style="text-align:center;">{{ $row['payment_status'] === 'paid' ? __('Paid') : ($row['payment_status'] === 'partial' ? __('Partially Paid') : __('Unpaid')) }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['entry_number'] ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="13" style="text-align:center;padding:10px;">{{ __('No purchase invoices match these filters.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6">{{ __('Total') }}</td>
                <td class="num">{{ number_format($summary['subtotal'], 3) }}</td>
                <td class="num">{{ number_format($summary['discount'], 3) }}</td>
                <td class="num">{{ number_format($summary['total'], 3) }}</td>
                <td class="num">{{ number_format($summary['paid'], 3) }}</td>
                <td class="num">{{ number_format($summary['remaining'], 3) }}</td>
                <td colspan="2"></td>
            </tr>
        </tfoot>
    </table>

    <div class="sec-title">{{ __('Supplier Payables') }} ({{ $summary['suppliers_count'] }} {{ __('suppliers') }})</div>
    <table class="pur-table">
        <thead>
            <tr>
                <th style="width:70px;">{{ __('Supplier Code') }}</th>
                <th>{{ __('Supplier') }}</th>
                <th style="width:50px;">{{ __('Invoices') }}</th>
                <th style="width:80px;">{{ __('Total') }}</th>
                <th style="width:80px;">{{ __('Paid') }}</th>
                <th style="width:80px;">{{ __('Remaining') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($suppliers as $row)
                <tr>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['code'] ?: '—' }}</td>
                    <td>{{ $row['supplier'] }}</td>
                    <td style="text-align:center;">{{ $row['invoices_count'] }}</td>
                    <td class="num">{{ number_format($row['total'], 3) }}</td>
                    <td class="num">{{ number_format($row['paid'], 3) }}</td>
                    <td class="num">{{ number_format($row['remaining'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;padding:10px;">{{ __('No supplier activity in this period.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">{{ __('Total Payables') }}</td>
                <td class="num">{{ number_format($summary['total'], 3) }}</td>
                <td class="num">{{ number_format($summary['paid'], 3) }}</td>
                <td class="num">{{ number_format($summary['remaining'], 3) }}</td>
            </tr>
        </tfoot>
    </table>

    <p style="font-size:10px;margin-top:8px;color:#475569;">
        {{ __('Overdue invoices:') }} {{ $summary['overdue_count'] }} —
        {{ __('overdue remaining:') }} {{ number_format($summary['overdue_remaining'], 3) }}
    </p>
@endsection
