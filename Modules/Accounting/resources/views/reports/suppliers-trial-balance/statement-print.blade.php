@extends('settings::layouts.printable')

@section('title', __('كشف حساب مورد'))
@section('report_title', __('كشف حساب مورد') . ': [' . $row['code'] . '] ' . $row['supplier'])

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('Period:') }}</strong> {{ $filters['from_date'] }} {{ __('to') }} {{ $filters['to_date'] }}</span>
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
        $amount = fn ($value) => $value > 0 ? number_format($value, 3) : '—';
        $balance = fn ($value) => number_format(abs($value), 3) . ' ' . ($value > 0 ? __('دائن') : ($value < 0 ? __('مدين') : ''));
    @endphp

    @include('accounting::reports._printed-search')

    <table class="report-table">
        <thead>
            <tr>
                <th style="width: 75px;">{{ __('التاريخ') }}</th>
                <th style="width: 110px;">{{ __('رقم القيد') }}</th>
                <th style="width: 100px;">{{ __('المرجع') }}</th>
                <th>{{ __('البيان') }}</th>
                <th class="text-end" style="width: 80px;">{{ __('مدين') }}</th>
                <th class="text-end" style="width: 80px;">{{ __('دائن') }}</th>
                <th class="text-end" style="width: 100px;">{{ __('الرصيد') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td colspan="6"><strong>{{ __('رصيد افتتاحي') }}</strong></td>
                <td class="text-end"><strong>{{ $balance($row['opening_net']) }}</strong></td>
            </tr>
            @forelse($row['lines'] as $line)
                <tr>
                    <td>{{ $line['entry_date'] }}</td>
                    <td>{{ $line['entry_number'] }}</td>
                    <td>{{ $line['reference'] ?: '—' }}</td>
                    <td>{{ $line['description'] ?: '—' }}</td>
                    <td class="text-end">{{ $amount($line['debit']) }}</td>
                    <td class="text-end">{{ $amount($line['credit']) }}</td>
                    <td class="text-end">{{ $balance($line['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center">{{ __('لا توجد حركات خلال الفترة') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr style="font-weight: 700;">
                <td colspan="4">{{ __('الإجمالي') }}</td>
                <td class="text-end">{{ number_format($row['period_debit'], 3) }}</td>
                <td class="text-end">{{ number_format($row['period_credit'], 3) }}</td>
                <td class="text-end">{{ $balance($row['net_balance']) }}</td>
            </tr>
        </tfoot>
    </table>
@endsection
