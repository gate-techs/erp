@extends('settings::layouts.printable')

@section('title', __('Deferred Revenue Balances'))
@section('report_title', __('Deferred Revenue Balances'))
@section('default_orientation', 'landscape')

@push('styles')
<style>
    .def-table { width: 100%; border-collapse: collapse; font-size: 9px; }
    .def-table th, .def-table td { border: 1px solid #d7dce3; padding: 3px 5px; }
    .def-table thead th { background: #eef2f7; font-size: 9px; font-weight: 700; text-align: center; }
    .def-table td.num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .def-table tfoot td { background: #eef2f7; font-weight: 700; font-size: 9.5px; }
</style>
@endpush

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('As Of Date:') }}</strong> {{ $filters['to_date'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Rules:') }}</strong> {{ $summary['rules_count'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Original Deferred Amount:') }}</strong> {{ number_format($summary['original_amount'], 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Recognised Revenue:') }}</strong> {{ number_format($summary['recognised_amount'], 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Remaining Balance:') }}</strong> {{ number_format($summary['balance'], 3) }}</span>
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

    <table class="def-table">
        <thead>
            <tr>
                <th>{{ __('Rule') }}</th>
                <th style="width:90px;">{{ __('Deferred Account') }}</th>
                <th style="width:90px;">{{ __('Revenue Account') }}</th>
                <th style="width:40px;">{{ __('Installments') }}</th>
                <th style="width:44px;">{{ __('Recognised Installments') }}</th>
                <th style="width:44px;">{{ __('Remaining Installments') }}</th>
                <th style="width:64px;">{{ __('Original Deferred Amount') }}</th>
                <th style="width:64px;">{{ __('Recognised Amount') }}</th>
                <th style="width:64px;">{{ __('Remaining Balance') }}</th>
                <th style="width:60px;">{{ __('Next Recognition') }}</th>
                <th style="width:58px;">{{ __('Last Recognised') }}</th>
                <th style="width:40px;">{{ __('Status') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['deferred_account']?->code }} {{ $row['deferred_account']?->name }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['revenue_account']?->code }} {{ $row['revenue_account']?->name }}</td>
                    <td style="text-align:center;">{{ $row['installment_months'] }}</td>
                    <td style="text-align:center;">{{ $row['runs_count'] }}</td>
                    <td style="text-align:center;">{{ $row['remaining_months'] }}</td>
                    <td class="num">{{ number_format($row['original_amount'], 3) }}</td>
                    <td class="num">{{ number_format($row['recognised_amount'], 3) }}</td>
                    <td class="num">{{ number_format($row['balance'], 3) }}</td>
                    <td class="num">{{ number_format($row['next_amount'], 3) }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $row['last_recognized_at'] ?: '—' }}</td>
                    <td style="text-align:center;">{{ $row['is_active'] ? __('Active') : __('Inactive') }}</td>
                </tr>
            @empty
                <tr><td colspan="12" style="text-align:center;padding:10px;">{{ __('No deferred revenue rules match these filters.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6">{{ __('Total') }}</td>
                <td class="num">{{ number_format($summary['original_amount'], 3) }}</td>
                <td class="num">{{ number_format($summary['recognised_amount'], 3) }}</td>
                <td class="num">{{ number_format($summary['balance'], 3) }}</td>
                <td colspan="3"></td>
            </tr>
        </tfoot>
    </table>

    @if(!empty($summary['shared_accounts']))
        <p style="font-size:9.5px;margin-top:8px;color:#92400e;">
            {{ __('More than one rule posts to the same deferred account:') }}
            @foreach($summary['shared_accounts'] as $shared)
                {{ $shared['code'] }} {{ $shared['name'] }} ({{ $shared['rules'] }} {{ __('rules') }})@if(!$loop->last), @endif
            @endforeach
            - {{ __('the account balance is shown once in the total, and each rule shows the same account balance.') }}
        </p>
    @endif
@endsection
