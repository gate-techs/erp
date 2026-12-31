{{-- The results of a ledger report on paper, with the columns the user arranged. --}}
@use('Modules\Accounting\Support\LedgerColumns')
@php
    $balance = fn (float $amount, bool $isDebitNormal) => number_format(abs($amount), 3) . ' <small>' . e(LedgerColumns::side($amount, $isDebitNormal)) . '</small>';
    $amount = fn (float $value) => abs($value) >= 0.0005 ? number_format($value, 3) : '—';
    $tooMany = fn (int $count) => __('Too many movements to list here (:count). Choose one account and a shorter period.', ['count' => number_format($count)]);
@endphp
<style>
    .ledger-print { width: 100%; table-layout: fixed; border-collapse: collapse; }
    .ledger-print th,
    .ledger-print td { font-size: 10px !important; padding: 4px !important; }
    .ledger-print .text-end { text-align: end; }
    .ledger-print .text-nowrap { white-space: nowrap; }
    .ledger-print td { overflow-wrap: anywhere; }
    .ledger-print .group-row td,
    .ledger-print .total-row td { background: #f1f5f9; font-weight: 700; border-block: 1px solid #cbd5e1; padding: 5px 6px; }
    .ledger-print .total-row td { border-top: 2px solid #334155; border-bottom: 3px double #334155; }
    .ledger-print .note-cell { text-align: center; color: #64748b; padding: 10px; }
    .ledger-print small { font-weight: normal; color: #64748b; }
</style>
<table class="report-table ledger-print">
    <thead>
        <tr>
            @foreach($columns as $column)
                <th @class(['text-end' => LedgerColumns::isAmount($column)]) style="width: {{ LedgerColumns::printedWidth($column, $columns) }}%;">{{ LedgerColumns::label($column) }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @if($lines_hidden)
            <tr><td colspan="{{ count($columns) }}" class="note-cell">{{ $tooMany($summary['count']) }}</td></tr>
        @endif

        @if($groups !== null)
            @foreach($groups as $group)
                <tr class="group-row">
                    @include('accounting::reports.ledger._total-cells', [
                        'label' => e($group['title']) . ($group['note'] ? ' <small>' . e(Str::limit($group['note'], 90)) . '</small>' : '')
                            . ($filters['group_by'] !== 'entry' ? ' — <small>' . e(__('Initial Balance:')) . '</small> ' . $balance($group['opening'], $group['is_debit_normal']) : ''),
                        'amounts' => ['debit' => $amount($group['debit']), 'credit' => $amount($group['credit']), 'balance' => $balance($group['closing'], $group['is_debit_normal'])],
                    ])
                </tr>
                @if($group['lines_omitted'] && $filters['group_by'] === 'account')
                    <tr><td colspan="{{ count($columns) }}" class="note-cell">{{ $tooMany($group['count']) }}</td></tr>
                @endif
                @foreach($group['lines'] as $line)
                    <tr>@include('accounting::reports.ledger._printed-line')</tr>
                @endforeach
            @endforeach
        @else
            @if(!$search_result)
                <tr class="group-row">
                    @include('accounting::reports.ledger._total-cells', [
                        'label' => e(__('Initial balance before') . ' ' . $filters['from_date']),
                        'amounts' => ['balance' => $balance($summary['opening'], $summary['is_debit_normal'])],
                    ])
                </tr>
            @endif
            @foreach($lines as $line)
                <tr>@include('accounting::reports.ledger._printed-line')</tr>
            @endforeach
        @endif

        @if(!$lines_hidden && !count($groups ?? $lines))
            <tr><td colspan="{{ count($columns) }}" class="note-cell">{{ __('No accounting transactions matching the filter criteria.') }}</td></tr>
        @endif

        {{-- In the body: a table footer is printed again on every page --}}
        <tr class="total-row">
            @include('accounting::reports.ledger._total-cells', [
                'label' => e($groups !== null ? __('Grand Total') : __('Period Movements & Ending Balance Total')),
                'amounts' => [
                    'debit' => number_format($summary['debit'], 3),
                    'credit' => number_format($summary['credit'], 3),
                    'balance' => $balance($summary['closing'], $summary['is_debit_normal']),
                ],
            ])
        </tr>
    </tbody>
</table>
