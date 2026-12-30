@extends('settings::layouts.printable')

@php
    use Modules\Accounting\Services\RegistrationFormsReportService as Report;

    $feeTypes = ['registration' => __('Registration fees'), 'tuition' => __('Tuition fees')];
    $numbers = ['money', 'percent'];
    $textColumns = count(array_filter($columns, fn ($column) => ! in_array($column[1], $numbers, true))) - 1;
    $meta = array_filter([
        __('Academic year') => $filters['year'],
        __('Branch') => $branches[$filters['cost_center_id']] ?? null,
        __('Stage') => $filters['stage'],
        __('Fee type') => $feeTypes[$filters['fee_type']] ?? null,
        __('Payment status') => $filters['status'] === 'paid' ? __('Paid (fully or partly)') : ($statuses[$filters['status']] ?? null),
        __('Registered from') => $filters['from_date'],
        __('Registered to') => $filters['to_date'],
        __('Number of forms') => number_format($summary['forms']),
        __('Amount due') => number_format($summary['net'], 3),
        __('Amount paid') => number_format($summary['paid'], 3),
        __('Remaining') => number_format($summary['remaining'], 3),
    ], fn ($value) => $value !== null);
@endphp

@section('title', __('Registration forms'))
@section('report_title', __('Registration forms'))
@section('default_orientation', 'landscape')

@push('styles')
<style>
    .rf-table { width: 100%; border-collapse: collapse; font-size: 6.5px; }
    .rf-table th, .rf-table td { border: 1px solid #d7dce3; padding: 2px; }
    .rf-table thead th, .rf-table tfoot td { background: #eef2f7; font-weight: 700; }
    .rf-table thead th { text-align: center; }
    .rf-table tr { page-break-inside: avoid; }
    .rf-table .num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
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
    @include('accounting::reports._printed-search', ['result' => ['count' => $summary['forms'], 'is_truncated' => false]])

    <table class="rf-table">
        <thead>
            <tr>
                <th rowspan="2">#</th>
                @foreach($groups as $group)
                    @if($group['label'] === '')
                        <th rowspan="2">{{ $columns[$group['columns'][0]][0] }}</th>
                    @else
                        <th colspan="{{ count($group['columns']) }}">{{ $group['label'] }}</th>
                    @endif
                @endforeach
            </tr>
            <tr>
                @foreach($groups as $group)
                    @if($group['label'] !== '')
                        @foreach($group['columns'] as $key)
                            <th>{{ $columns[$key][0] }}</th>
                        @endforeach
                    @endif
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    @foreach($columns as $key => [, $type])
                        <td @if(in_array($type, $numbers, true)) class="num" @endif @if(! in_array($type, ['text', 'status'], true)) dir="ltr" @endif>{{ Report::display($row[$key], $type) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) + 1 }}" style="text-align: center; padding: 8px;">{{ __('No registration forms match the filters.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="{{ $textColumns + 1 }}">{{ __('Total') }}</td>
                @foreach($columns as $key => [, $type])
                    @if(isset($totals[$key]))
                        <td class="num" dir="ltr">{{ Report::display($totals[$key], $type) }}</td>
                    @endif
                @endforeach
                <td></td>
            </tr>
        </tfoot>
    </table>
@endsection
