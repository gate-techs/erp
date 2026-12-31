@extends('settings::layouts.printable')

@section('title', __('Collections by fee type'))
@section('report_title', __('Collections by fee type'))
@section('default_orientation', 'portrait')

@push('styles')
<style>
    .cf-table { width: 100%; border-collapse: collapse; font-size: 9.5px; margin-bottom: 6px; }
    .cf-table th, .cf-table td { border: 1px solid #d7dce3; padding: 3px 6px; }
    .cf-table thead th { background: #eef2f7; font-size: 9.5px; font-weight: 700; text-align: center; }
    .cf-table td.num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .cf-table tfoot td { background: #eef2f7; font-weight: 700; }
    .cf-sec { background:#eef2f7; font-size: 10.5px; font-weight: 700; padding: 5px 8px; margin: 10px 0 4px; }
</style>
@endpush

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('From:') }}</strong> {{ $filters['from_date'] }}</span>
        <span>•</span>
        <span><strong>{{ __('To:') }}</strong> {{ $filters['to_date'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Payments:') }}</strong> {{ $payments_count }}</span>
        <span>•</span>
        <span><strong>{{ __('Total:') }}</strong> {{ number_format($total, 3) }}</span>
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
    @include('accounting::reports.students._settlements-note')

    <div class="cf-sec">{{ __('Collections by fee type') }}</div>
    <table class="cf-table">
        <thead>
            <tr>
                <th>{{ __('Fee type') }}</th>
                <th style="width:70px;">{{ __('Payments') }}</th>
                <th style="width:100px;">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($types as $row)
                <tr>
                    <td>{{ $row['fee_name'] }}</td>
                    <td class="num">{{ $row['count'] }}</td>
                    <td class="num">{{ number_format($row['amount'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="3" style="text-align:center;padding:8px;">{{ __('No collections in this period.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td>{{ __('Total') }}</td>
                <td class="num">{{ $payments_count }}</td>
                <td class="num">{{ number_format($total, 3) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="cf-sec">{{ __('Daily collections') }}</div>
    <table class="cf-table">
        <thead>
            <tr>
                <th>{{ __('Date') }}</th>
                <th style="width:100px;">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($days as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td class="num">{{ number_format($row['amount'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="2" style="text-align:center;padding:8px;">{{ __('Nothing to show.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr><td>{{ __('Total') }}</td><td class="num">{{ number_format($total, 3) }}</td></tr>
        </tfoot>
    </table>

    <div class="cf-sec">{{ __('Monthly collections') }}</div>
    <table class="cf-table">
        <thead>
            <tr>
                <th>{{ __('Month') }}</th>
                <th style="width:100px;">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($months as $row)
                <tr>
                    <td>{{ $row['month'] }}</td>
                    <td class="num">{{ number_format($row['amount'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="2" style="text-align:center;padding:8px;">{{ __('Nothing to show.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr><td>{{ __('Total') }}</td><td class="num">{{ number_format($total, 3) }}</td></tr>
        </tfoot>
    </table>
@endsection
