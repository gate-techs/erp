@extends('settings::layouts.printable')

@section('title', __('Student and parent balances'))
@section('report_title', __('Student and parent balances'))
@section('default_orientation', 'landscape')

@push('styles')
<style>
    .sb-table { width: 100%; border-collapse: collapse; font-size: 9px; margin-bottom: 6px; }
    .sb-table th, .sb-table td { border: 1px solid #d7dce3; padding: 3px 5px; }
    .sb-table thead th { background: #eef2f7; font-size: 9px; font-weight: 700; text-align: center; }
    .sb-table td.num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .sb-table tfoot td { background: #eef2f7; font-weight: 700; font-size: 9.5px; }
    .sb-sec { background:#eef2f7; font-size: 10.5px; font-weight: 700; padding: 5px 8px; margin: 10px 0 4px; }
</style>
@endpush

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('As Of Date:') }}</strong> {{ $filters['to_date'] }}</span>
        <span>•</span>
        @if($filteredCostCenter)
            <span><strong>{{ __('Cost Center') }}:</strong> {{ $filteredCostCenter->name }}</span>
            <span>•</span>
        @endif
        <span><strong>{{ __('Fees charged') }}:</strong> {{ number_format($expected_total, 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Paid and settled') }}:</strong> {{ number_format($paid_total, 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Remaining:') }}</strong> {{ number_format($remaining_total, 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Printed At:') }}</strong> {{ $printedAt->format('Y-m-d H:i') }}</span>
    </div>
@endsection

@section('content')
    @include('accounting::reports._printed-search')

    <div class="sb-sec">{{ __('Balances per student') }}</div>
    <table class="sb-table">
        <thead>
            <tr>
                <th style="width:60px;">{{ __('Student code') }}</th>
                <th>{{ __('Student') }}</th>
                <th>{{ __('Parent') }}</th>
                <th style="width:70px;">{{ __('Cost Center') }}</th>
                <th style="width:95px;">{{ __('Fees charged') }}</th>
                <th style="width:95px;">{{ __('Paid and settled') }}</th>
                <th style="width:95px;">{{ __('Remaining') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($students as $row)
                <tr>
                    <td style="text-align:center;">{{ $row['code'] ?: '—' }}</td>
                    <td>{{ $row['student'] }}</td>
                    <td>{{ $row['parent'] }}</td>
                    <td>{{ $row['cost_center'] }}</td>
                    <td class="num">{{ number_format($row['expected'], 3) }}</td>
                    <td class="num">{{ number_format($row['paid'], 3) }}</td>
                    <td class="num">{{ number_format($row['remaining'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;padding:8px;">{{ __('No student fees found.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4">{{ __('Total') }}</td>
                <td class="num">{{ number_format($expected_total, 3) }}</td>
                <td class="num">{{ number_format($paid_total, 3) }}</td>
                <td class="num">{{ number_format($remaining_total, 3) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="sb-sec">{{ __('Balances per parent') }}</div>
    <table class="sb-table">
        <thead>
            <tr>
                <th>{{ __('Parent') }}</th>
                <th style="width:70px;">{{ __('Students') }}</th>
                <th style="width:95px;">{{ __('Fees charged') }}</th>
                <th style="width:95px;">{{ __('Paid and settled') }}</th>
                <th style="width:95px;">{{ __('Remaining') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($parents as $row)
                <tr>
                    <td>{{ $row['parent'] }}</td>
                    <td class="num">{{ $row['students'] }}</td>
                    <td class="num">{{ number_format($row['expected'], 3) }}</td>
                    <td class="num">{{ number_format($row['paid'], 3) }}</td>
                    <td class="num">{{ number_format($row['remaining'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="text-align:center;padding:8px;">{{ __('Nothing to show.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">{{ __('Total') }}</td>
                <td class="num">{{ number_format($expected_total, 3) }}</td>
                <td class="num">{{ number_format($paid_total, 3) }}</td>
                <td class="num">{{ number_format($remaining_total, 3) }}</td>
            </tr>
        </tfoot>
    </table>
@endsection
