@extends('settings::layouts.printable')

@section('title', __('Student overdue fees'))
@section('report_title', __('Student overdue fees'))
@section('default_orientation', 'landscape')

@push('styles')
<style>
    .so-table { width: 100%; border-collapse: collapse; font-size: 9px; margin-bottom: 6px; }
    .so-table th, .so-table td { border: 1px solid #d7dce3; padding: 3px 5px; }
    .so-table thead th { background: #eef2f7; font-size: 9px; font-weight: 700; text-align: center; }
    .so-table td.num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .so-table tfoot td { background: #eef2f7; font-weight: 700; font-size: 9.5px; }
    .so-sec { background:#eef2f7; font-size: 10.5px; font-weight: 700; padding: 5px 8px; margin: 10px 0 4px; }
</style>
@endpush

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('As Of Date:') }}</strong> {{ $as_of }}</span>
        <span>•</span>
        <span><strong>{{ __('Students:') }}</strong> {{ $students_count }}</span>
        <span>•</span>
        <span><strong>{{ __('Total overdue:') }}</strong> {{ number_format($total, 3) }}</span>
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

    <p style="font-size: 9px; color: #64748b; margin: 4px 0;">{{ __('The books hold no due date per installment, so the days late count from the date the fee was entered. A student who pays by installments can appear here before the next one is due.') }}</p>

    <div class="so-sec">{{ __('Overdue by student') }}</div>
    <table class="so-table">
        <thead>
            <tr>
                <th style="width:60px;">{{ __('Student code') }}</th>
                <th>{{ __('Student') }}</th>
                <th>{{ __('Parent') }}</th>
                <th style="width:70px;">{{ __('Cost Center') }}</th>
                <th style="width:55px;">{{ __('Documents') }}</th>
                <th style="width:85px;">{{ __('Oldest entry date') }}</th>
                <th style="width:70px;">{{ __('Max days late') }}</th>
                <th style="width:90px;">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($students as $row)
                <tr>
                    <td style="text-align:center;">{{ $row['code'] ?: '—' }}</td>
                    <td>{{ $row['student'] }}</td>
                    <td>{{ $row['parent'] }}</td>
                    <td>{{ $row['cost_center'] }}</td>
                    <td class="num">{{ $row['documents'] }}</td>
                    <td style="text-align:center;">{{ $row['oldest_date'] }}</td>
                    <td class="num">{{ $row['max_days'] }}</td>
                    <td class="num">{{ number_format($row['amount'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;padding:8px;">{{ __('No overdue fees as of this date.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="7">{{ __('Total') }}</td>
                <td class="num">{{ number_format($total, 3) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="so-sec">{{ __('Overdue documents') }}</div>
    <table class="so-table">
        <thead>
            <tr>
                <th style="width:60px;">{{ __('Student code') }}</th>
                <th>{{ __('Student') }}</th>
                <th>{{ __('Fee') }}</th>
                <th>{{ __('Document') }}</th>
                <th style="width:85px;">{{ __('Entry Date') }}</th>
                <th style="width:70px;">{{ __('Days late') }}</th>
                <th style="width:90px;">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($documents as $row)
                <tr>
                    <td style="text-align:center;">{{ $row['code'] ?: '—' }}</td>
                    <td>{{ $row['student'] }}</td>
                    <td>{{ $row['fee_name'] }}</td>
                    <td>{{ $row['document'] }}</td>
                    <td style="text-align:center;">{{ $row['due_date'] }}</td>
                    <td class="num">{{ $row['days'] }}</td>
                    <td class="num">{{ number_format($row['amount'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;padding:8px;">{{ __('Nothing to show.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6">{{ __('Total') }}</td>
                <td class="num">{{ number_format($total, 3) }}</td>
            </tr>
        </tfoot>
    </table>
@endsection
