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
        <span><strong>{{ __('Period:') }}</strong> {{ $filters['period'] ?? $filters['from_date'] . ' ' . __('to') . ' ' . $filters['to_date'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Installments:') }}</strong> {{ $summary['lines_count'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Total Depreciation:') }}</strong> {{ number_format($summary['total_amount'], 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Posted:') }}</strong> {{ number_format($summary['posted_amount'], 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Pending:') }}</strong> {{ number_format($summary['pending_amount'], 3) }}</span>
        <span>•</span>
        @if($filteredCostCenter)
            <span><strong>{{ __('Cost Center') }}:</strong> {{ $filteredCostCenter->name }}</span>
            <span>•</span>
        @endif
        <span><strong>{{ __('Printed At:') }}</strong> {{ $printedAt->format('Y-m-d H:i') }}</span>
    </div>
@endsection

@section('content')
    @include('accounting::reports._printed-search', ['result' => $searchResult])

@if($listsInstallments)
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
            @forelse($lines as $line)
                <tr>
                    <td style="text-align:center;white-space:nowrap;">{{ $line->period_key }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $line->depreciation_date->format('Y-m-d') }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $line->asset_code }}</td>
                    <td>{{ $line->asset_name }}</td>
                    <td style="text-align:center;">{{ $line->period_number }} / {{ $line->total_periods }}</td>
                    <td class="num">{{ number_format($line->amount, 3) }}</td>
                    <td class="num">{{ number_format($line->accumulated_after, 3) }}</td>
                    <td class="num">{{ number_format($line->net_book_value_after, 3) }}</td>
                    <td style="text-align:center;">{{ $line->status_label }}</td>
                    <td style="text-align:center;white-space:nowrap;">{{ $line->entry_number ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center;padding:10px;">{{ __('No depreciation installments in this period.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5">{{ __('Total') }}</td>
                <td class="num">{{ number_format($summary['total_amount'], 3) }}</td>
                <td colspan="4"></td>
            </tr>
        </tfoot>
    </table>
@else
    <table class="dep-table">
        <thead>
            <tr>
                <th>{{ __('Month') }}</th>
                <th>{{ __('Installments') }}</th>
                <th>{{ __('Total Depreciation') }}</th>
                <th>{{ __('Posted') }}</th>
                <th>{{ __('Pending') }}</th>
                <th>{{ __('Draft') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($months as $month)
                <tr>
                    <td style="text-align:center;">{{ $month->period_key }}</td>
                    <td class="num">{{ number_format($month->lines_count) }}</td>
                    <td class="num">{{ number_format($month->total_amount, 3) }}</td>
                    <td class="num">{{ number_format($month->posted_amount, 3) }}</td>
                    <td class="num">{{ number_format($month->pending_amount, 3) }}</td>
                    <td class="num">{{ number_format($month->draft_amount, 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center;padding:10px;">{{ __('No depreciation installments in this period.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td>{{ __('Total') }}</td>
                <td class="num">{{ number_format($summary['lines_count']) }}</td>
                <td class="num">{{ number_format($summary['total_amount'], 3) }}</td>
                <td class="num">{{ number_format($summary['posted_amount'], 3) }}</td>
                <td class="num">{{ number_format($summary['pending_amount'], 3) }}</td>
                <td class="num">{{ number_format($summary['draft_amount'], 3) }}</td>
            </tr>
        </tfoot>
    </table>
@endif
@endsection
