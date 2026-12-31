{{-- A financial statement of StatementService: $columns and $rows. --}}
@php
    $shared = array_filter([
        'entity_id' => $filters['entity_id'],
        'cost_center_id' => $filters['cost_center_id'],
        'journal_id' => $filters['journal_id'],
        'status' => $filters['status'],
        'group_by' => 'account',
    ]);
    $ledger = auth()->user()->can('accounting.reports.general-ledger') ? route('accounting.reports.general-ledger', $shared) : '';
@endphp
@include('accounting::reports._statement-tools')
<div class="card shadow-sm border-0">
    <div class="table-responsive statement-scroll">
        <table class="table table-hover mb-0 statement-table" data-tree data-open-level="{{ request('level', 2) }}" data-ledger="{{ $ledger }}">
            <thead>
                <tr class="text-muted">
                    <th class="statement-name">{{ __('Account') }}</th>
                    @foreach($columns as $column)
                        <th class="text-end" style="min-width: 115px;" @if($column['query'] !== null) data-query="{{ http_build_query($column['query']) }}" @endif>{{ $column['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $row)
                    <tr class="row-{{ $row['type'] }} {{ $row['is_final'] ? 'row-final' : '' }}" data-depth="{{ $row['depth'] }}"
                        @if($row['account_id']) data-query="account_id={{ $row['account_id'] }}" @elseif($row['account_set']) data-query="account_set={{ $row['account_set'] }}" @endif>
                        <td class="statement-name" style="padding-inline-start: {{ 0.65 + $row['depth'] * 1.1 }}rem;">
                            @if($row['has_children'])
                                <button type="button" class="tree-toggle" aria-expanded="true" aria-label="{{ __('Toggle Sub-accounts') }}: {{ $row['label'] }}"><i class="bx bx-chevron-right"></i></button>
                            @else
                                <span class="tree-space"></span>
                            @endif
                            @if($row['code'])<span class="text-primary me-1">[{{ $row['code'] }}]</span>@endif
                            <span class="text-dark">{{ $row['label'] }}</span>
                        </td>
                        @foreach($columns as $column)
                            @php $value = $row['values'][$column['key']]; @endphp
                            <td @class(['text-end text-nowrap', 'is-previous' => str_starts_with($column['key'], 'previous_')])>@include('accounting::reports._statement-value')</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
