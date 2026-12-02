@extends('settings::layouts.printable')

@section('title', __('Resigned & Terminated Employees Report'))
@section('report_title', __('Resigned & Terminated Employees Report'))

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('Period') }}:</strong> {{ $resolvedDateRange['start_date'] ?? '-' }} — {{ $resolvedDateRange['end_date'] ?? '-' }}</span>
        <span>•</span>
        <span><strong>{{ __('Total Exits') }}:</strong> {{ $kpis['total_exits'] ?? 0 }}</span>
        <span>•</span>
        <span style="color: #b45309;"><strong>{{ __('Resigned') }}:</strong> {{ $kpis['resigned_count'] ?? 0 }}</span>
        <span>•</span>
        <span style="color: #991b1b;"><strong>{{ __('Terminated') }}:</strong> {{ $kpis['terminated_count'] ?? 0 }}</span>
        <span>•</span>
        <span style="color: #1e40af;"><strong>{{ __('Total Net Settlement') }}:</strong> {{ number_format($kpis['total_net_settlement'] ?? 0, 2) }}</span>
    </div>
@endsection

@section('content')
<table class="report-table">
    <thead>
        <tr>
            <th style="width: 35px; text-align: center;">#</th>
            <th>{{ __('Employee Code') }}</th>
            <th>{{ __('Employee Name') }}</th>
            <th>{{ __('Department') }}</th>
            <th>{{ __('Branch') }}</th>
            <th style="text-align: center;">{{ __('Status') }}</th>
            <th style="text-align: center;">{{ __('Hire Date') }}</th>
            <th style="text-align: center;">{{ __('Last Working Day') }}</th>
            <th>{{ __('Leaving Reason') }}</th>
            <th style="text-align: center;">{{ __('Clearance Status') }}</th>
            <th style="text-align: center;">{{ __('Net Settlement') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse($records as $index => $row)
            <tr>
                <td style="text-align: center; color: #64748b;">{{ $index + 1 }}</td>
                <td style="font-weight: 700;">{{ $row->employee_code }}</td>
                <td>
                    <strong>{{ $row->employee_name }}</strong>
                    <div style="font-size: 9.5px; color: #64748b;">{{ $row->job_title }}</div>
                </td>
                <td>{{ $row->department_name }}</td>
                <td>{{ $row->branch_name }}</td>
                <td style="text-align: center;">{{ $row->status_label }}</td>
                <td style="text-align: center;">{{ $row->hire_date }}</td>
                <td style="text-align: center; font-weight: bold; color: #991b1b;">{{ $row->exit_date }}</td>
                <td>{{ $row->leaving_reason_label }}</td>
                <td style="text-align: center;">{{ $row->clearance_status_label }}</td>
                <td style="text-align: center; font-weight: bold;">{{ number_format($row->net_settlement, 2) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="11" style="text-align: center; padding: 25px; color: #64748b;">
                    {{ __('No resigned or terminated employees found') }}
                </td>
            </tr>
        @endforelse
    </tbody>
</table>
@endsection
