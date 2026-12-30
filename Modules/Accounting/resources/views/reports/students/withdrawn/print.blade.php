@extends('settings::layouts.printable')

@php
    use Modules\Accounting\Services\RegistrationFormsReportService as Report;

    $meta = array_filter([
        __('Academic year') => $filters['year'] === 'all' ? __('All years') : $filters['year'],
        __('Branch') => $branches[$filters['branch']] ?? null,
        __('Stage') => $filters['stage'],
        __('Request status') => $statuses[$filters['status']] ?? null,
        __('Withdrawn from') => $filters['from_date'],
        __('Withdrawn to') => $filters['to_date'],
        __('Students withdrawn') => number_format($summary['students']),
    ], fn ($value) => $value !== null);
@endphp

@section('title', __('Students withdrawn'))
@section('report_title', __('Students withdrawn'))
@section('default_orientation', 'landscape')

@push('styles')
<style>
    .wd-table { width: 100%; border-collapse: collapse; font-size: 8px; }
    .wd-table th, .wd-table td { border: 1px solid #d7dce3; padding: 3px; }
    .wd-table thead th, .wd-table tfoot td { background: #eef2f7; font-weight: 700; }
    .wd-table tr { page-break-inside: avoid; }
    .wd-table .num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
</style>
@endpush

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 4px 14px; font-size: 11px; margin-top: 4px;">
        @foreach($meta as $label => $value)
            <span><strong>{{ $label }}:</strong> {{ $value }}</span>
        @endforeach
    </div>
@endsection

@section('content')
    @include('accounting::reports._printed-search', ['result' => ['count' => $summary['requests'], 'is_truncated' => false]])

    <table class="wd-table">
        <thead><tr><th>#</th>@foreach($columns as [$label])<th>{{ $label }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    @foreach($columns as $key => [, $type])
                        <td @if($type === 'money') class="num" @endif @if($type !== 'text') dir="ltr" @endif>{{ Report::display($row[$key], $type) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) + 1 }}" style="text-align: center; padding: 8px;">{{ __('No withdrawal requests match the filters.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot><tr><td colspan="8">{{ __('Total') }}</td>@foreach($totals as $total)<td class="num" dir="ltr">{{ number_format($total, 3) }}</td>@endforeach<td colspan="3"></td></tr></tfoot>
    </table>
@endsection
