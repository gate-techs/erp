@extends('settings::layouts.printable')

@section('title', __('Manager Dashboard'))
@section('report_title', __('Manager Dashboard'))

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('As Of Date:') }}</strong> {{ $filters['as_of'] }}</span>
        @if($filteredCostCenter)
            <span>•</span>
            <span><strong>{{ __('Cost Center') }}:</strong> {{ $filteredCostCenter->name }}</span>
        @endif
        <span>•</span>
        <span><strong>{{ __('Printed At:') }}</strong> {{ $printedAt->format('Y-m-d H:i') }}</span>
    </div>
@endsection

@section('content')
    @php
        // Negative amounts print in parentheses so RTL does not push the minus to the wrong side
        $money = fn ($value) => $value < 0 ? '(' . number_format(abs($value), 3) . ')' : number_format((float) $value, 3);

        $indicators = [
            __('Cash and banks') => $cash['total'],
            __('Receivables') => $receivables,
            __('Payables') => $payables,
            __('Overdue payables') . " ({$overdue_payables['count']})" => $overdue_payables['amount'],
            __('Revenue this month') . " ({$month_label})" => $month['revenue'],
            __('Expenses this month') . " ({$month_label})" => $month['expenses'],
            __('Net this month') => $month['net'],
            __('Revenue this year') => $year['revenue'],
            __('Expenses this year') => $year['expenses'],
            __('Net this year') => $year['net'],
        ];
    @endphp

    @include('accounting::reports._printed-search')

    <table class="report-table" data-search-skip>
        <thead><tr><th>{{ __('Indicator') }}</th><th class="text-end" style="width: 140px;">{{ __('Amount') }}</th></tr></thead>
        <tbody>
            @foreach($indicators as $label => $value)
                <tr><td>{{ $label }}</td><td class="text-end">{{ $money($value) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h4 style="margin: 16px 0 0;">{{ __('Cash and banks') }}</h4>
    <table class="report-table">
        <thead>
            <tr>
                <th>{{ __('Account') }}</th>
                <th style="width: 80px;">{{ __('Type') }}</th>
                <th style="width: 110px;">{{ __('Account Code') }}</th>
                <th class="text-end" style="width: 140px;">{{ __('Balance') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($cash['rows'] as $account)
                <tr>
                    <td>{{ $account['name'] }}</td>
                    <td>{{ $account['type'] === 'cash' ? __('Cash') : __('Bank') }}</td>
                    <td>{{ $account['account_code'] ?: '—' }}</td>
                    <td class="text-end">{{ $money($account['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center">{{ __('No cash or bank accounts yet.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot><tr style="font-weight: 700;"><td colspan="3">{{ __('Total') }}</td><td class="text-end">{{ $money($cash['total']) }}</td></tr></tfoot>
    </table>

    <h4 style="margin: 16px 0 0;">{{ __('Top expense accounts this month') }} ({{ $month_label }})</h4>
    <table class="report-table">
        <thead>
            <tr>
                <th style="width: 110px;">{{ __('Account Code') }}</th>
                <th>{{ __('Account') }}</th>
                <th class="text-end" style="width: 140px;">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($top_expenses as $expense)
                <tr>
                    <td>{{ $expense['code'] }}</td>
                    <td>{{ $expense['name'] }}</td>
                    <td class="text-end">{{ $money($expense['amount']) }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="text-center">{{ __('No expenses recorded this month.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot><tr style="font-weight: 700;"><td colspan="2">{{ __('Total') }}</td><td class="text-end">{{ $money($month['expenses']) }}</td></tr></tfoot>
    </table>
@endsection
