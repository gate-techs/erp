@extends('settings::layouts.printable')

@section('title', __('ميزان الطلاب'))
@section('report_title', __('ميزان الطلاب'))
@section('default_orientation', 'landscape')

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('Period:') }}</strong> {{ $filters['from_date'] }} {{ __('to') }} {{ $filters['to_date'] }}</span>
        <span>•</span>
        <span><strong>{{ __('عدد الطلاب:') }}</strong> {{ $summary['students_count'] }}</span>
        <span>•</span>
        <span><strong>{{ __('صافي المستحق:') }}</strong> {{ number_format($summary['net_receivable'], 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Printed At:') }}</strong> {{ $printedAt->format('Y-m-d H:i') }}</span>
    </div>
@endsection

@section('content')
    <table class="report-table" style="width: 100%; border-collapse: collapse; font-size: 10.5px;">
        <thead>
            <tr style="text-align: center; background-color: #f1f5f9;">
                <th rowspan="2" style="text-align: start; min-width: 280px;">{{ __('Student') }}</th>
                <th colspan="2" style="border-inline: 1px solid #cbd5e1;">{{ __('Opening Balance') }}</th>
                <th colspan="2" style="border-inline: 1px solid #cbd5e1;">{{ __('Period Movements') }}</th>
                <th colspan="2">{{ __('Ending Balance') }}</th>
            </tr>
            <tr style="text-align: center; background-color: #f8fafc;">
                <th style="width: 85px; text-align: end;">{{ __('Debit') }}</th>
                <th style="width: 85px; text-align: end; border-inline-end: 1px solid #cbd5e1;">{{ __('Credit') }}</th>
                <th style="width: 85px; text-align: end;">{{ __('Debit') }}</th>
                <th style="width: 85px; text-align: end; border-inline-end: 1px solid #cbd5e1;">{{ __('Credit') }}</th>
                <th style="width: 85px; text-align: end;">{{ __('Debit') }}</th>
                <th style="width: 85px; text-align: end;">{{ __('Credit') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td style="text-align: start;">
                        @if(($row['code'] ?? '') !== '' && ($row['code'] ?? '') !== $row['student'])
                            <span style="font-weight: bold; margin-inline-end: 6px;">[{{ $row['code'] }}]</span>
                        @endif
                        <span>{{ $row['student'] }}</span>
                        <span style="font-size: 9px; color: #64748b; margin-inline-start: 4px;">({{ $row['documents_count'] }} {{ __('حركة') }})</span>
                        @if(!empty($row['is_deleted']))
                            <span style="font-size: 9px; color: #991b1b; margin-inline-start: 4px;">({{ __('منسحب / محذوف') }})</span>
                        @endif
                        @if($row['parent'] && $row['parent'] !== '—')
                            <span style="font-size: 9px; color: #64748b; margin-inline-start: 4px;">({{ $row['parent'] }})</span>
                        @endif
                    </td>
                    <td style="text-align: end;">
                        {{ $row['opening_debit'] > 0 ? number_format($row['opening_debit'], 3) : '—' }}
                    </td>
                    <td style="text-align: end; border-inline-end: 1px solid #e2e8f0;">
                        {{ $row['opening_credit'] > 0 ? number_format($row['opening_credit'], 3) : '—' }}
                    </td>
                    <td style="text-align: end;">
                        {{ $row['period_debit'] > 0 ? number_format($row['period_debit'], 3) : '—' }}
                    </td>
                    <td style="text-align: end; border-inline-end: 1px solid #e2e8f0;">
                        {{ $row['period_credit'] > 0 ? number_format($row['period_credit'], 3) : '—' }}
                    </td>
                    <td style="text-align: end; font-weight: 600;">
                        {{ $row['closing_debit'] > 0 ? number_format($row['closing_debit'], 3) : '—' }}
                    </td>
                    <td style="text-align: end; font-weight: 600;">
                        {{ $row['closing_credit'] > 0 ? number_format($row['closing_credit'], 3) : '—' }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" style="text-align: center; padding: 24px; color: #64748b;">
                        {{ __('لا توجد حركات أو أرصدة طلاب تطابق معايير الفلترة.') }}
                    </td>
                </tr>
            @endforelse
        </tbody>

        @if(!empty($rows))
            <tfoot>
                <tr style="background-color: #f1f5f9; font-weight: 800; font-size: 11px; border-top: 2px solid #334155; border-bottom: 3px double #334155;">
                    <td style="padding: 7px 8px; color: #1e293b; white-space: nowrap;">
                        {{ __('Grand Total') }} ({{ $summary['students_count'] }})
                        @if(!empty($reconciliation['is_reconciled']))
                            <span style="color: #166534; font-size: 9.5px; margin-inline-start: 6px;">(✔ {{ __('مطابق للأستاذ العام') }})</span>
                        @elseif(isset($reconciliation['gl_net']))
                            <span style="color: #991b1b; font-size: 9.5px; margin-inline-start: 6px;">(⚠ {{ __('الأستاذ العام:') }} {{ number_format($reconciliation['gl_net'], 3) }})</span>
                        @endif
                    </td>
                    <td style="text-align: end; padding: 7px 8px; color: #1e293b;">
                        {{ number_format($summary['opening_debit'], 3) }}
                    </td>
                    <td style="text-align: end; padding: 7px 8px; color: #1e293b; border-inline-end: 1px solid #cbd5e1;">
                        {{ number_format($summary['opening_credit'], 3) }}
                    </td>
                    <td style="text-align: end; padding: 7px 8px; color: #1e293b;">
                        {{ number_format($summary['period_debit'], 3) }}
                    </td>
                    <td style="text-align: end; padding: 7px 8px; color: #1e293b; border-inline-end: 1px solid #cbd5e1;">
                        {{ number_format($summary['period_credit'], 3) }}
                    </td>
                    <td style="text-align: end; padding: 7px 8px; color: #1e293b;">
                        {{ number_format($summary['closing_debit'], 3) }}
                    </td>
                    <td style="text-align: end; padding: 7px 8px; color: #1e293b;">
                        {{ number_format($summary['closing_credit'], 3) }}
                    </td>
                </tr>
            </tfoot>
        @endif
    </table>
@endsection
