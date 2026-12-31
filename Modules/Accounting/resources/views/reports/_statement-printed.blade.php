{{-- A financial statement on paper. Many columns are printed as several tables, each with the names of the accounts. --}}
@include('accounting::reports._printed-search')
<style>
    .statement-print { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
    .statement-print th, .statement-print td { font-size: 10px !important; padding: 4px 5px !important; }
    .statement-print .amount { text-align: end; white-space: nowrap; }
    .statement-print th.amount { white-space: normal; }
    .statement-print .row-section td { background: #f8fafc; font-weight: 700; }
    .statement-print .row-group td { font-weight: 600; }
    .statement-print .row-total td { background: #eef2f7; font-weight: 700; border-top: 1px solid #64748b; }
    .statement-print .row-final td { border-top: 2px solid #334155; border-bottom: 3px double #334155; }
    .statement-print + .statement-print { break-before: page; }
</style>
@foreach(array_chunk($columns, request('orientation') === 'landscape' ? 8 : 5) as $part)
    <table class="report-table statement-print">
        <thead>
            <tr>
                <th style="text-align: start;">{{ __('Account') }}</th>
                @foreach($part as $column)
                    <th class="amount">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                <tr class="row-{{ $row['type'] }} {{ $row['is_final'] ? 'row-final' : '' }}">
                    <td style="padding-inline-start: {{ 5 + $row['depth'] * 10 }}px !important;">@if($row['code'])[{{ $row['code'] }}] @endif{{ $row['label'] }}</td>
                    @foreach($part as $column)
                        @php $value = $row['values'][$column['key']]; @endphp
                        <td class="amount">@include('accounting::reports._statement-value')</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
@endforeach
