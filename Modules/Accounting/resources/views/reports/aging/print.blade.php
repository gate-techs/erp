@extends('settings::layouts.printable')

@section('title', __('Aging of Receivables and Payables'))
@section('report_title', __('Aging of Receivables and Payables'))
@section('default_orientation', 'landscape')

@push('styles')
<style>
    .ag-table { width: 100%; border-collapse: collapse; font-size: 9px; margin-bottom: 6px; }
    .ag-table th, .ag-table td { border: 1px solid #d7dce3; padding: 3px 5px; }
    .ag-table thead th { background: #eef2f7; font-size: 9px; font-weight: 700; text-align: center; }
    .ag-table td.num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .ag-table tfoot td { background: #eef2f7; font-weight: 700; font-size: 9.5px; }
    .ag-sec { background:#eef2f7; font-size: 10.5px; font-weight: 700; padding: 5px 8px; margin: 10px 0 4px; }
</style>
@endpush

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('As Of Date:') }}</strong> {{ $filters['as_of'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Total Receivables:') }}</strong> {{ number_format($receivables['total'], 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Total Payables:') }}</strong> {{ number_format($payables['total'], 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Printed At:') }}</strong> {{ $printedAt->format('Y-m-d H:i') }}</span>
    </div>
@endsection

@section('content')
    @php $labels = \Modules\Accounting\Services\ManagementReportsService::bucketLabels(); @endphp

    <div class="ag-sec">{{ __('Receivables by account') }}</div>
    <table class="ag-table">
        <thead>
            <tr>
                <th style="width:70px;">{{ __('Code') }}</th>
                <th>{{ __('Account') }}</th>
                @foreach($labels as $label)<th style="width:64px;">{{ $label }}</th>@endforeach
                <th style="width:72px;">{{ __('Total') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($receivables['accounts'] as $row)
                <tr>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['party_code'] }}</td>
                    <td>{{ $row['party'] }}</td>
                    @foreach(array_keys($labels) as $key)<td class="num">{{ $row[$key] > 0 ? number_format($row[$key], 3) : '—' }}</td>@endforeach
                    <td class="num">{{ number_format($row['remaining'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;padding:8px;">{{ __('No open receivables as of this date.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">{{ __('Total') }}</td>
                @foreach(array_keys($labels) as $key)<td class="num">{{ number_format($receivables['buckets'][$key], 3) }}</td>@endforeach
                <td class="num">{{ number_format($receivables['total'], 3) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="ag-sec">{{ __('Payables by supplier') }}</div>
    <table class="ag-table">
        <thead>
            <tr>
                <th style="width:70px;">{{ __('Supplier Code') }}</th>
                <th>{{ __('Supplier') }}</th>
                <th style="width:40px;">{{ __('Invoices') }}</th>
                @foreach($labels as $label)<th style="width:64px;">{{ $label }}</th>@endforeach
                <th style="width:72px;">{{ __('Total') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($payables['suppliers'] as $row)
                <tr>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['party_code'] }}</td>
                    <td>{{ $row['party'] }}</td>
                    <td style="text-align:center;">{{ $row['invoices'] }}</td>
                    @foreach(array_keys($labels) as $key)<td class="num">{{ $row[$key] > 0 ? number_format($row[$key], 3) : '—' }}</td>@endforeach
                    <td class="num">{{ number_format($row['remaining'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align:center;padding:8px;">{{ __('No open payables as of this date.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">{{ __('Total') }}</td>
                @foreach(array_keys($labels) as $key)<td class="num">{{ number_format($payables['buckets'][$key], 3) }}</td>@endforeach
                <td class="num">{{ number_format($payables['total'], 3) }}</td>
            </tr>
        </tfoot>
    </table>

    @if(!empty($payables['rows']))
        <div class="ag-sec">{{ __('Payables documents') }}</div>
        <table class="ag-table" style="table-layout: fixed;">
            <thead>
                <tr>
                    <th style="width:105px;">{{ __('Document') }}</th>
                    <th>{{ __('Supplier') }}</th>
                    <th style="width:58px;">{{ __('Date') }}</th>
                    <th style="width:58px;">{{ __('Due Date') }}</th>
                    <th style="width:66px;">{{ __('Total') }}</th>
                    <th style="width:66px;">{{ __('Paid') }}</th>
                    <th style="width:70px;">{{ __('Remaining') }}</th>
                    <th style="width:44px;">{{ __('Days Overdue') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($payables['rows'] as $row)
                    <tr>
                        <td style="text-align:center;white-space:nowrap;">{{ $row['document'] }}</td>
                        <td>{{ $row['party'] }}</td>
                        <td style="text-align:center;white-space:nowrap;">{{ $row['date'] }}</td>
                        <td style="text-align:center;white-space:nowrap;">{{ $row['due_date'] ?: '—' }}</td>
                        <td class="num">{{ number_format($row['total'], 3) }}</td>
                        <td class="num">{{ number_format($row['paid'], 3) }}</td>
                        <td class="num">{{ number_format($row['remaining'], 3) }}</td>
                        <td style="text-align:center;">{{ $row['days_label'] }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="6">{{ __('Total') }}</td>
                    <td class="num">{{ number_format($payables['total'], 3) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    @endif

    <div class="ag-sec">{{ __('Reconciliation with the ledger') }}</div>
    <table class="ag-table" style="table-layout: fixed;">
        <thead>
            <tr>
                <th style="width:150px;">{{ __('Item') }}</th>
                <th style="width:140px;">{{ __('Receivables') }}</th>
                <th style="width:140px;">{{ __('Payables') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ __('As shown above') }}</td>
                <td class="num">{{ number_format($reconciliation['receivable_documents'], 3) }}</td>
                <td class="num">{{ number_format($reconciliation['payable_documents'], 3) }}</td>
            </tr>
            <tr>
                <td>{{ __('Ledger balance') }}</td>
                <td class="num">{{ number_format($reconciliation['receivable_ledger'], 3) }}</td>
                <td class="num">{{ number_format($reconciliation['payable_ledger'], 3) }}</td>
            </tr>
            <tr>
                <td>{{ __('Difference') }}</td>
                <td class="num">{{ number_format($reconciliation['receivable_ledger'] - $reconciliation['receivable_documents'], 3) }}</td>
                <td class="num">{{ number_format($reconciliation['payable_ledger'] - $reconciliation['payable_documents'], 3) }}</td>
            </tr>
        </tbody>
    </table>
@endsection
