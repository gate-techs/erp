@extends('settings::layouts.printable')

@section('title', __('Fixed Asset Register'))
@section('report_title', __('Fixed Asset Register'))
@section('default_orientation', 'landscape')

@push('styles')
<style>
    .fa-table { width: 100%; border-collapse: collapse; font-size: 9px; }
    .fa-table th, .fa-table td { border: 1px solid #d7dce3; padding: 3px 5px; }
    .fa-table thead th { background: #eef2f7; font-size: 9px; font-weight: 700; text-align: center; }
    .fa-table td.num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .fa-table tfoot td { background: #eef2f7; font-weight: 700; font-size: 9.5px; }
</style>
@endpush

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('As Of Date:') }}</strong> {{ $filters['to_date'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Assets:') }}</strong> {{ $summary['assets_count'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Total Cost:') }}</strong> {{ number_format($summary['cost'], 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Accumulated Depreciation:') }}</strong> {{ number_format($summary['accumulated'], 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Net Book Value:') }}</strong> {{ number_format($summary['net_book_value'], 3) }}</span>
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

    <table class="fa-table">
        <thead>
            <tr>
                <th style="width:60px;">{{ __('Asset Code') }}</th>
                <th>{{ __('Asset Name') }}</th>
                <th style="width:70px;">{{ __('Status') }}</th>
                <th style="width:62px;">{{ __('Purchase Date') }}</th>
                <th style="width:70px;">{{ __('Cost') }}</th>
                <th style="width:60px;">{{ __('Salvage Value') }}</th>
                <th style="width:72px;">{{ __('Opening Accumulated Depreciation') }}</th>
                <th style="width:72px;">{{ __('Accumulated Depreciation') }}</th>
                <th style="width:72px;">{{ __('Net Book Value') }}</th>
                <th style="width:64px;">{{ __('Monthly Depreciation') }}</th>
                <th style="width:60px;">{{ __('Due But Not Posted') }}</th>
                <th style="width:40px;">{{ __('Useful Life (Months)') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['code'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td style="text-align:center;">{{ $row['status']?->label() }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['purchase_date'] }}</td>
                    <td class="num">{{ number_format($row['cost'], 3) }}</td>
                    <td class="num">{{ number_format($row['salvage_value'], 3) }}</td>
                    <td class="num">{{ number_format($row['opening_accumulated'], 3) }}</td>
                    <td class="num">{{ number_format($row['accumulated'], 3) }}</td>
                    <td class="num">{{ number_format($row['net_book_value'], 3) }}</td>
                    <td class="num">{{ number_format($row['monthly_depreciation'], 3) }}</td>
                    <td class="num">{{ number_format($row['pending_due'], 3) }}</td>
                    <td style="text-align:center;">{{ $row['useful_life_months'] }}</td>
                </tr>
            @empty
                <tr><td colspan="12" style="text-align:center;padding:10px;">{{ __('No fixed assets match these filters.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4">{{ __('Total (excluding disposed)') }}</td>
                <td class="num">{{ number_format($summary['cost'], 3) }}</td>
                <td></td>
                <td></td>
                <td class="num">{{ number_format($summary['accumulated'], 3) }}</td>
                <td class="num">{{ number_format($summary['net_book_value'], 3) }}</td>
                <td></td>
                <td class="num">{{ number_format($summary['pending_due'], 3) }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    <p style="font-size:10px;margin-top:8px;color:#475569;">
        {{ __('Active:') }} {{ $summary['active_count'] }} —
        {{ __('Paused:') }} {{ $summary['paused_count'] }} —
        {{ __('Fully Depreciated:') }} {{ $summary['fully_depreciated_count'] }} —
        {{ __('Disposed:') }} {{ $summary['disposed_count'] }}
        ({{ __('cost of disposed assets:') }} {{ number_format($summary['disposed_cost'], 3) }})
    </p>
@endsection
