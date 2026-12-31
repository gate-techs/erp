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
        @if($receivables)
            <span><strong>{{ __('Total Receivables:') }}</strong> {{ number_format($receivables['total'], 3) }}</span>
            <span>•</span>
        @endif
        @if($payables)
            <span><strong>{{ __('Total Payables:') }}</strong> {{ number_format($payables['total'], 3) }}</span>
            <span>•</span>
        @endif
        @if($filteredCostCenter)
            <span><strong>{{ __('Cost Center') }}:</strong> {{ $filteredCostCenter->name }}</span>
            <span>•</span>
        @endif
        <span><strong>{{ __('Printed At:') }}</strong> {{ $printedAt->format('Y-m-d H:i') }}</span>
    </div>
@endsection

@section('content')
    @include('accounting::reports._printed-search')

    @php
        $labels = \Modules\Accounting\Services\AgingService::columnLabels();
        $sides = array_filter(['receivables' => $receivables, 'payables' => $payables]);
        $titles = [
            'receivables' => [__('Receivables by customer'), __('No open receivables as of this date.'), __('Receivables')],
            'payables' => [__('Payables by supplier'), __('No open payables as of this date.'), __('Payables')],
        ];
        $amount = fn (float $value) => abs($value) < 0.0005 ? '—' : number_format($value, 3);
    @endphp

    @foreach($sides as $name => $side)
        <div class="ag-sec">{{ $titles[$name][0] }}</div>
        <table class="ag-table" style="table-layout: fixed;">
            <thead>
                <tr>
                    <th style="width:84px;">{{ $name === 'payables' ? __('Supplier Code') : __('Type') }}</th>
                    <th>{{ $name === 'payables' ? __('Supplier') : __('Party') }}</th>
                    @foreach($labels as $label)<th style="width:60px;">{{ $label }}</th>@endforeach
                    <th style="width:66px;">{{ __('Total') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($side['parties'] as $row)
                    <tr>
                        <td style="text-align:center;overflow-wrap:anywhere;">{{ $name === 'payables' ? $row['party_code'] : $row['party_type'] }}</td>
                        <td>{{ $row['party'] }}</td>
                        @foreach(array_keys($labels) as $key)<td class="num"><span dir="ltr">{{ $amount($row[$key]) }}</span></td>@endforeach
                        <td class="num"><span dir="ltr">{{ number_format($row['balance'], 3) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($labels) + 3 }}" style="text-align:center;padding:8px;">{{ $titles[$name][1] }}</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2">{{ __('Total') }}</td>
                    @foreach([...array_keys($labels), 'balance'] as $key)<td class="num"><span dir="ltr">{{ number_format($side['totals'][$key], 3) }}</span></td>@endforeach
                </tr>
            </tfoot>
        </table>
    @endforeach

    @if(!empty($payables['documents']))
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
                @foreach($payables['documents'] as $row)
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
                    <td class="num">{{ number_format(array_sum(array_column($payables['documents'], 'remaining')), 3) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    @endif

    <div class="ag-sec">{{ __('Reconciliation with the ledger') }}</div>
    <table class="ag-table" data-search-skip>
        <tbody>
            @foreach($sides as $name => $side)
                <tr style="font-weight:700;"><td>{{ $titles[$name][2] }}</td><td class="num" style="width:140px;"><span dir="ltr">{{ number_format($side['total'], 3) }}</span></td></tr>
                @foreach($side['accounts'] as $account)
                    <tr><td style="padding-inline-start:24px;">{{ $account->code }} — {{ $account->name }}</td><td class="num"><span dir="ltr">{{ number_format($account->balance, 3) }}</span></td></tr>
                @endforeach
                <tr><td>{{ __('Difference') }}</td><td class="num"><span dir="ltr">{{ number_format($side['difference'], 3) }}</span></td></tr>
            @endforeach
        </tbody>
    </table>
@endsection
