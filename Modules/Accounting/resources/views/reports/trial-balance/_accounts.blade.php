@if($filters['is_tree'])
    @include('accounting::reports._statement-assets')
@endif
<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 {{ $filters['is_tree'] ? 'statement-table' : '' }}" id="trialBalanceTable" @if($filters['is_tree']) data-tree data-open-level="0" @endif>
            <thead>
                <tr class="table-light text-muted border-bottom text-center">
                    <th rowspan="2" class="text-start" style="min-width: 300px;">{{ __('Account') }}</th>
                    <th colspan="2" class="border-start border-end py-1">{{ __('Opening Balance') }}</th>
                    <th colspan="2" class="border-end py-1">{{ __('Period Movements') }}</th>
                    <th colspan="2" class="py-1">{{ __('Ending Balance') }}</th>
                </tr>
                <tr class="table-light text-muted border-bottom text-center">
                    <th style="width: 105px;" class="border-start text-end py-1">{{ __('Debit') }}</th>
                    <th style="width: 105px;" class="border-end text-end py-1">{{ __('Credit') }}</th>
                    <th style="width: 105px;" class="text-end py-1">{{ __('Debit') }}</th>
                    <th style="width: 105px;" class="border-end text-end py-1">{{ __('Credit') }}</th>
                    <th style="width: 105px;" class="text-end py-1">{{ __('Debit') }}</th>
                    <th style="width: 105px;" class="text-end py-1">{{ __('Credit') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    @php
                        $acc = $row['account'];
                        $glUrl = route('accounting.reports.general-ledger', [
                            'account_id' => $acc->id,
                            'from_date'  => $filters['from_date'],
                            'to_date'    => $filters['to_date'],
                            'entity_id'  => $filters['entity_id'],
                            'cost_center_id' => request('cost_center_id'),
                            'status'     => $filters['status'],
                        ]);
                    @endphp
                    <tr @class(['table-light fw-bold' => $row['is_parent']]) data-depth="{{ $row['depth'] }}" data-drill="{{ $glUrl }}">
                        <td class="text-start" @if($row['depth']) style="padding-inline-start: {{ 0.65 + $row['depth'] * 1.25 }}rem;" @endif>
                            @if($row['is_parent'])
                                <button type="button" class="tree-toggle" aria-expanded="true" aria-label="{{ __('Toggle Sub-accounts') }}: {{ $acc->name }}"><i class="bx bx-chevron-right"></i></button>
                                <span class="text-primary me-1">[{{ $acc->code }}]</span>
                                <span class="text-dark">{{ $acc->name }}</span>
                            @else
                            <a href="{{ $glUrl }}" class="account-link text-dark fw-semibold text-decoration-none" title="{{ __('View General Ledger for Account') }}">
                                <span class="fw-bold text-primary me-1">[{{ $acc->code }}]</span>
                                <span>{{ $acc->name }}</span>
                            </a>
                            @endif
                            @if($acc->account_type)
                                <small class="text-muted ms-1">({{ $acc->account_type->label() }})</small>
                            @endif
                        </td>
                        <td class="text-end border-start text-secondary">
                            {{ $row['initial_debit'] > 0 ? number_format($row['initial_debit'], 3) : '—' }}
                        </td>
                        <td class="text-end border-end text-secondary">
                            {{ $row['initial_credit'] > 0 ? number_format($row['initial_credit'], 3) : '—' }}
                        </td>
                        <td class="text-end text-dark">
                            {{ $row['period_debit'] > 0 ? number_format($row['period_debit'], 3) : '—' }}
                        </td>
                        <td class="text-end border-end text-dark">
                            {{ $row['period_credit'] > 0 ? number_format($row['period_credit'], 3) : '—' }}
                        </td>
                        <td class="text-end fw-bold text-dark">
                            {{ $row['ending_debit'] > 0 ? number_format($row['ending_debit'], 3) : '—' }}
                        </td>
                        <td class="text-end fw-bold text-dark">
                            {{ $row['ending_credit'] > 0 ? number_format($row['ending_credit'], 3) : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            {{ __('No accounting transactions matching the filter criteria.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>

            @if(!empty($rows))
                <tfoot>
                    <tr class="table-light fw-bold border-top border-dark border-2">
                        <td class="text-center py-3 text-dark">
                            <div class="d-flex align-items-center justify-content-between px-2">
                                <span>{{ __('Grand Total') }}</span>
                                @if($summary['is_balanced'])
                                    <span class="text-success font-11">✔ {{ __('Balanced') }}</span>
                                @else
                                    <span class="text-danger font-11">⚠ {{ __('Difference:') }} {{ number_format(abs($summary['ending_debit'] - $summary['ending_credit']), 3) }}</span>
                                @endif
                            </div>
                        </td>
                        <td class="text-end border-start py-3 text-dark text-nowrap">
                            {{ number_format($summary['initial_debit'], 3) }}
                        </td>
                        <td class="text-end border-end py-3 text-dark text-nowrap">
                            {{ number_format($summary['initial_credit'], 3) }}
                        </td>
                        <td class="text-end py-3 text-dark text-nowrap">
                            {{ number_format($summary['period_debit'], 3) }}
                        </td>
                        <td class="text-end border-end py-3 text-dark text-nowrap">
                            {{ number_format($summary['period_credit'], 3) }}
                        </td>
                        <td class="text-end py-3 text-dark text-nowrap">
                            {{ number_format($summary['ending_debit'], 3) }}
                        </td>
                        <td class="text-end py-3 text-dark text-nowrap">
                            {{ number_format($summary['ending_credit'], 3) }}
                        </td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>
