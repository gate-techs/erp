@extends('settings::layouts.printable')

@section('title', __('Item Card and Stock Movement'))
@section('report_title', __('Item Card and Stock Movement'))
@section('default_orientation', 'landscape')

@push('styles')
<style>
    .ic-table { width: 100%; border-collapse: collapse; font-size: 9px; margin-bottom: 6px; }
    .ic-table th, .ic-table td { border: 1px solid #d7dce3; padding: 3px 5px; }
    .ic-table thead th { background: #eef2f7; font-size: 9px; font-weight: 700; text-align: center; }
    .ic-table td.num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .ic-table tfoot td { background: #eef2f7; font-weight: 700; font-size: 9.5px; }
    .ic-sec { background:#eef2f7; font-size: 10.5px; font-weight: 700; padding: 5px 8px; margin: 10px 0 4px; }
    .ic-note { font-size: 9px; color: #92400e; margin: 6px 0 0; }
</style>
@endpush

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('Period:') }}</strong> {{ $filters['from_date'] }} {{ __('to') }} {{ $filters['to_date'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Items:') }}</strong> {{ count($rows) }}</span>
        <span>•</span>
        <span><strong>{{ __('In Value:') }}</strong> {{ number_format($summary['in_amount'], 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Printed At:') }}</strong> {{ $printedAt->format('Y-m-d H:i') }}</span>
    </div>
@endsection

@section('content')
    <div class="ic-sec">{{ __('Stock Summary') }}</div>
    <table class="ic-table">
        <thead>
            <tr>
                <th style="width:64px;">{{ __('Item Code') }}</th>
                <th>{{ __('Item Name') }}</th>
                <th style="width:56px;">{{ __('Opening Balance') }}</th>
                <th style="width:44px;">{{ __('In') }}</th>
                <th style="width:40px;">{{ __('Out') }}</th>
                <th style="width:56px;">{{ __('Closing Balance') }}</th>
                <th style="width:70px;">{{ __('In Value') }}</th>
                <th style="width:64px;">{{ __('Average Price') }}</th>
                <th style="width:52px;">{{ __('Recorded Stock') }}</th>
                <th style="width:48px;">{{ __('Difference') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['code'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td class="num">{{ number_format($row['opening_qty'], 3) }}</td>
                    <td class="num">{{ number_format($row['in_qty'], 3) }}</td>
                    <td class="num">{{ number_format($row['out_qty'], 3) }}</td>
                    <td class="num">{{ number_format($row['closing_qty'], 3) }}</td>
                    <td class="num">{{ number_format($row['in_amount'], 3) }}</td>
                    <td class="num">{{ number_format($row['average_price'], 3) }}</td>
                    <td class="num">{{ $row['recorded_qty'] === null ? '—' : number_format($row['recorded_qty'], 3) }}</td>
                    <td class="num">{{ $row['difference'] === null ? '—' : number_format($row['difference'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center;padding:8px;">{{ __('No items match these filters.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">{{ __('Total') }}</td>
                <td class="num">{{ number_format($summary['opening_qty'], 3) }}</td>
                <td class="num">{{ number_format($summary['in_qty'], 3) }}</td>
                <td class="num">{{ number_format($summary['out_qty'], 3) }}</td>
                <td class="num">{{ number_format($summary['closing_qty'], 3) }}</td>
                <td class="num">{{ number_format($summary['in_amount'], 3) }}</td>
                <td></td>
                <td></td>
                <td class="num">{{ number_format($summary['difference'], 3) }}</td>
            </tr>
        </tfoot>
    </table>
    <p class="ic-note">{{ __('An item has a difference until its warehouse has an opening count: the purchases of the old system are here, but what was used of them is not.') }}</p>

    <div class="ic-sec">{{ __('Movements') }} ({{ $filters['from_date'] }} - {{ $filters['to_date'] }})</div>
    <table class="ic-table">
        <thead>
            <tr>
                <th style="width:64px;">{{ __('Item Code') }}</th>
                <th style="width:56px;">{{ __('Date') }}</th>
                <th style="width:80px;">{{ __('Document') }}</th>
                <th>{{ __('Details') }}</th>
                <th style="width:44px;">{{ __('In') }}</th>
                <th style="width:40px;">{{ __('Out') }}</th>
                <th style="width:70px;">{{ __('Unit Price') }}</th>
                <th style="width:76px;">{{ __('Amount') }}</th>
                <th style="width:64px;">{{ __('Balance') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($movements as $row)
                <tr>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['item_code'] }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['date'] }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['document'] }}</td>
                    <td>{{ $row['party'] }}</td>
                    <td class="num">{{ number_format($row['in_qty'], 3) }}</td>
                    <td class="num">{{ number_format($row['out_qty'], 3) }}</td>
                    <td class="num">{{ number_format($row['unit_price'], 3) }}</td>
                    <td class="num">{{ number_format($row['amount'], 3) }}</td>
                    <td class="num">{{ number_format($row['balance_qty'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align:center;padding:8px;">{{ __('No stock movements in this period.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
