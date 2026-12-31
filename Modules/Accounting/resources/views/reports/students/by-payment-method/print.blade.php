@extends('settings::layouts.printable')

@section('title', __('Collections by payment method'))
@section('report_title', __('Collections by payment method'))
@section('default_orientation', 'portrait')

@push('styles')
<style>
    .sp-table { width: 100%; border-collapse: collapse; font-size: 9.5px; margin-bottom: 6px; }
    .sp-table th, .sp-table td { border: 1px solid #d7dce3; padding: 3px 6px; }
    .sp-table thead th { background: #eef2f7; font-size: 9.5px; font-weight: 700; text-align: center; }
    .sp-table td.num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .sp-table tfoot td { background: #eef2f7; font-weight: 700; }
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

    <table class="sp-table">
        <thead>
            <tr>
                <th>{{ __('Payment method') }}</th>
                <th style="width:80px;">{{ __('Payments') }}</th>
                <th style="width:110px;">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($methods as $row)
                <tr>
                    <td>{{ $row['method'] }}</td>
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

    @if(count($settlements))
        <p style="font-size: 11px; font-weight: 700; margin: 12px 0 4px;">{{ __('Settled without money') }}</p>
        <table class="sp-table">
            <thead>
                <tr>
                    <th>{{ __('Account') }}</th>
                    <th style="width:80px;">{{ __('Entries') }}</th>
                    <th style="width:110px;">{{ __('Amount') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($settlements as $row)
                    <tr>
                        <td>{{ $row['method'] }}</td>
                        <td class="num">{{ $row['count'] }}</td>
                        <td class="num">{{ number_format($row['amount'], 3) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>{{ __('Total') }}</td>
                    <td class="num">{{ $settlements_count }}</td>
                    <td class="num">{{ number_format($settlements_total, 3) }}</td>
                </tr>
            </tfoot>
        </table>
    @endif
@endsection
