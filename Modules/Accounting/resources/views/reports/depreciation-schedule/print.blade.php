@extends('settings::layouts.printable')

@section('title', __('Depreciation Schedule'))
@section('report_title', __('Depreciation Schedule'))
@section('default_orientation', 'landscape')

@push('styles')
<style>
    .dep-table { width: 100%; border-collapse: collapse; font-size: 9px; }
    .dep-table th, .dep-table td { border: 1px solid #d7dce3; padding: 3px 5px; }
    .dep-table thead th { background: #eef2f7; font-size: 9px; font-weight: 700; text-align: center; }
    .dep-table td.num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .dep-table tfoot td { background: #eef2f7; font-weight: 700; font-size: 9.5px; }
</style>
@endpush

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('Period:') }}</strong> {{ $filters['from_date'] }} {{ __('to') }} {{ $filters['to_date'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Installments:') }}</strong> {{ $summary['lines_count'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Total Depreciation:') }}</strong> {{ number_format($summary['total_amount'], 2) }}</span>
        <span>•</span>
        <span><strong>{{ __('Posted:') }}</strong> {{ number_format($summary['posted_amount'], 2) }}</span>
        <span>•</span>
        <span><strong>{{ __('Pending:') }}</strong> {{ number_format($summary['pending_amount'], 2) }}</span>
        <span>•</span>
        <span><strong>{{ __('Printed At:') }}</strong> {{ $printedAt->format('Y-m-d H:i') }}</span>
    </div>
@endsection

@section('content')
    <table class="dep-table">
        <thead>
            <tr>
                <th style="width:60px;">{{ __('Period') }}</th>
                <th style="width:58px;">{{ __('Date') }}</th>
                <th style="width:58px;">{{ __('Asset Code') }}</th>
                <th>{{ __('Asset Name') }}</th>
                <th style="width:52px;">{{ __('Installment') }}</th>
                <th style="width:66px;">{{ __('Depreciation Amount') }}</th>
                <th style="width:66px;">{{ __('Accumulated After') }}</th>
                <th style="width:66px;">{{ __('Net Book Value After') }}</th>
                <th style="width:52px;">{{ __('Status') }}</th>
                <th style="width:70px;">{{ __('Journal Entry') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['period_key'] }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['date'] }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['asset_code'] }}</td>
                    <td>{{ $row['asset_name'] }}</td>
                    <td style="text-align:center;">{{ $row['period_number'] }} / {{ $row['total_periods'] }}</td>
                    <td class="num">{{ number_format($row['amount'], 2) }}</td>
                    <td class="num">{{ number_format($row['accumulated_after'], 2) }}</td>
                    <td class="num">{{ number_format($row['net_book_value_after'], 2) }}</td>
                    <td style="text-align:center;">{{ __(ucfirst($row['status'])) }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['entry_number'] ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center;padding:10px;">{{ __('No depreciation installments in this period.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5">{{ __('Total') }}</td>
                <td class="num">{{ number_format($summary['total_amount'], 2) }}</td>
                <td colspan="4"></td>
            </tr>
        </tfoot>
    </table>
@endsection
