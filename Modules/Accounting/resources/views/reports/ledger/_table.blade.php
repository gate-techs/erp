{{--
    Results of the general ledger and of the account statement: groups that open, or one list of
    movements. They are loaded again on their own when a filter changes (see report-live.js).
--}}
@use('Modules\Accounting\Support\LedgerColumns')
@php
    $openWith = request()->only(['entity_id', 'fiscal_year_id', 'cost_center_id', 'from_date', 'to_date', 'status']);
    $canOpenStatement = auth()->user()->can('accounting.reports.account-statement');
    $balance = fn (float $amount, bool $isDebitNormal) => view('accounting::reports.ledger._balance', compact('amount', 'isDebitNormal'))->render();
    $amount = fn (float $value) => abs($value) >= 0.0005 ? number_format($value, 3) : '—';
    $isWholeLedger = !array_filter(Arr::only($filters, ['account_id', 'account_set', 'journal_id', 'cost_center_id', 'party_type', 'party', 'group']));
@endphp
<template data-live-search-result>@include('accounting::reports._search-result', ['result' => $search_result])</template>

<div class="card shadow-sm border-0">
    <div class="table-responsive ledger-scroll" data-live-scroll>
        <table class="table align-middle mb-0" id="ledgerTable">
            <thead>
                <tr class="table-light text-muted">
                    @foreach($columns as $column)
                        <th @class(['text-end' => LedgerColumns::isAmount($column), 'balance-title' => $column === 'balance']) style="min-width: {{ LedgerColumns::width($column) }}px;">{{ LedgerColumns::label($column) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @if($groups !== null)
                    @forelse($groups as $group)
                        @php $rows = 'group_' . $loop->index; @endphp
                        <tr class="account-row cursor-pointer {{ $group['is_open'] ? 'is-open' : '' }}" data-target="{{ $rows }}">
                            @include('accounting::reports.ledger._total-cells', [
                                'label' => view('accounting::reports.ledger._group-title', compact('group', 'balance', 'openWith', 'canOpenStatement', 'filters'))->render(),
                                'amounts' => [
                                    'debit' => $amount($group['debit']),
                                    'credit' => $amount($group['credit']),
                                    'balance' => $balance($group['closing'], $group['is_debit_normal']),
                                ],
                            ])
                        </tr>

                        @if($group['lines_omitted'])
                            <tr class="movement-row {{ $rows }} {{ $group['is_open'] ? '' : 'd-none' }}">
                                <td colspan="{{ count($columns) }}" class="text-center py-3 text-muted">
                                    @if($filters['group'])
                                        {{ __('This account has too many movements to show at once. Choose a shorter period.') }}
                                    @else
                                        <a href="{{ request()->fullUrlWithQuery(['group' => $group['key'], 'search' => null, 'page' => null]) }}" class="fw-semibold" data-load-group="{{ $group['key'] }}" data-loading="{{ __('Loading...') }}">
                                            {{ __('Show the movements') }}
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @endif

                        @foreach($group['lines'] as $line)
                            <tr class="movement-row {{ $rows }} {{ $group['is_open'] ? '' : 'd-none' }}">
                                @include('accounting::reports.ledger._line')
                            </tr>
                        @endforeach
                    @empty
                        <tr><td colspan="{{ count($columns) }}" class="text-center py-5 text-muted">{{ __('No accounting transactions matching the filter criteria.') }}</td></tr>
                    @endforelse
                @else
                    @if(!$search_result)
                        <tr class="balance-row">
                            @include('accounting::reports.ledger._total-cells', [
                                'label' => e($brought_forward === null ? __('Initial balance before') . ' ' . $filters['from_date'] : __('Balance brought forward from the previous page')),
                                'amounts' => ['balance' => $balance($brought_forward ?? $summary['opening'], $summary['is_debit_normal'])],
                            ])
                        </tr>
                    @endif

                    @forelse($lines as $line)
                        <tr class="movement-row">@include('accounting::reports.ledger._line')</tr>
                    @empty
                        <tr><td colspan="{{ count($columns) }}" class="text-center py-5 text-muted">{{ __('No accounting transactions matching the filter criteria.') }}</td></tr>
                    @endforelse
                @endif
            </tbody>
            <tfoot>
                <tr class="table-light fw-bold">
                    @php
                        // The accounts of a whole ledger have nothing left between them
                        $isBalanced = $groups !== null && $isWholeLedger && abs($summary['debit'] - $summary['credit']) < 0.0005;
                        $label = $groups !== null ? __('Grand Total') : __('Period Movements & Ending Balance Total');
                    @endphp
                    @include('accounting::reports.ledger._total-cells', [
                        'label' => '<span class="d-block text-center">' . e($label) . '</span>',
                        'amounts' => [
                            'debit' => number_format($summary['debit'], 3),
                            'credit' => number_format($summary['credit'], 3),
                            'balance' => $isBalanced ? '<span class="text-success">✔ ' . e(__('Balanced')) . '</span>' : $balance($summary['closing'], $summary['is_debit_normal']),
                        ],
                    ])
                </tr>
            </tfoot>
        </table>
    </div>

    @if($pages?->hasPages())
        <div class="card-footer py-3">{{ $pages->onEachSide(1)->links() }}</div>
    @endif
</div>
