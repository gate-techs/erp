@extends('settings::layouts.printable')

@section('title', __('Journal Book'))
@section('report_title', __('Journal Book'))

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('Period:') }}</strong> {{ $filters['from_date'] }} {{ __('to') }} {{ $filters['to_date'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Entries:') }}</strong> {{ $summary['entries_count'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Total Debit:') }}</strong> {{ number_format($summary['total_debit'], 3) }}</span>
        <span>•</span>
        <span><strong>{{ __('Total Credit:') }}</strong> {{ number_format($summary['total_credit'], 3) }}</span>
        <span>•</span>
        @if($filteredCostCenter)
            <span><strong>{{ __('Cost Center') }}:</strong> {{ $filteredCostCenter->name }}</span>
            <span>•</span>
        @endif
        <span><strong>{{ __('Printed At:') }}</strong> {{ $printedAt->format('Y-m-d H:i') }}</span>
    </div>
@endsection

@section('content')
    @include('accounting::reports._printed-search', ['result' => $search_result])

    @if($entriesOmitted)
        <p style="text-align:center;color:#64748b;">
            {{ __('Too many entries to print here (:count). Choose a shorter period or one journal, or export the report to Excel.', ['count' => number_format($summary['entries_count'])]) }}
        </p>
    @endif

    @forelse($journals as $group)
        <div style="margin-bottom: 14px;">
            <div style="background:#f1f5f9;padding:6px 10px;font-weight:bold;font-size:12px;display:flex;justify-content:space-between;">
                <span>{{ $group['name'] }}</span>
                <span>{{ __('Entries') }}: {{ $group['entries_count'] }} — {{ __('Debit') }}: {{ number_format($group['total_debit'], 3) }} — {{ __('Credit') }}: {{ number_format($group['total_credit'], 3) }}</span>
            </div>
            @unless($entriesOmitted)
            <table class="report-table" style="width:100%;border-collapse:collapse;font-size:10.5px;">
                <thead>
                    <tr style="background:#f8fafc;text-align:center;">
                        <th style="width:95px;text-align:start;">{{ __('Entry Number') }}</th>
                        <th style="width:70px;">{{ __('Date') }}</th>
                        <th style="width:90px;text-align:start;">{{ __('Account Code') }}</th>
                        <th style="text-align:start;">{{ __('Account') }}</th>
                        <th style="text-align:start;">{{ __('Description') }}</th>
                        <th style="width:80px;text-align:start;">{{ __('Cost Center') }}</th>
                        <th style="width:85px;text-align:end;">{{ __('Debit') }}</th>
                        <th style="width:85px;text-align:end;">{{ __('Credit') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($group['entries'] as $entry)
                        @foreach($entry->lines as $index => $line)
                            <tr>
                                <td style="text-align:start;white-space:nowrap;">{{ $index === 0 ? $entry->entry_number : '' }}</td>
                                <td style="text-align:center;white-space:nowrap;">{{ $index === 0 ? $entry->entry_date?->format('Y-m-d') : '' }}</td>
                                <td style="text-align:start;font-family:monospace;">{{ $line->account?->code }}</td>
                                <td style="text-align:start;">{{ $line->account?->name }}</td>
                                <td style="text-align:start;color:#475569;">{{ $line->description ?: ($index === 0 ? $entry->narration : '') }}</td>
                                <td style="text-align:start;">{{ $line->costCenter?->name }}</td>
                                <td style="text-align:end;">{{ (float) $line->debit > 0 ? number_format((float) $line->debit, 3) : '—' }}</td>
                                <td style="text-align:end;">{{ (float) $line->credit > 0 ? number_format((float) $line->credit, 3) : '—' }}</td>
                            </tr>
                        @endforeach
                        <tr style="background:#fcfdff;font-weight:600;">
                            <td colspan="6" style="text-align:end;padding:3px 10px;font-size:10px;color:#475569;">
                                {{ __('Entry Total') }} — {{ $entry->narration }}
                            </td>
                            <td style="text-align:end;">{{ number_format((float) $entry->lines->sum('debit'), 3) }}</td>
                            <td style="text-align:end;">{{ number_format((float) $entry->lines->sum('credit'), 3) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @endunless
        </div>
    @empty
        <p style="text-align:center;color:#64748b;">{{ __('No journal entries in this period.') }}</p>
    @endforelse

    <table class="report-table" style="width:100%;border-collapse:collapse;font-size:11px;margin-top:8px;">
        <tfoot>
            <tr style="background:#f1f5f9;font-weight:bold;">
                <td style="text-align:start;padding:7px 10px;" colspan="6">{{ __('Grand Total') }}</td>
                <td style="text-align:end;padding:7px 10px;width:85px;">{{ number_format($summary['total_debit'], 3) }}</td>
                <td style="text-align:end;padding:7px 10px;width:85px;">{{ number_format($summary['total_credit'], 3) }}</td>
            </tr>
        </tfoot>
    </table>
@endsection
