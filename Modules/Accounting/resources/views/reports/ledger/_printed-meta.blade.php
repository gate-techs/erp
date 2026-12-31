@use('Modules\Accounting\Support\LedgerParty')
@php
    $partyType = $filters['party'] ? LedgerParty::type($filters['party']) : $filters['party_type'];
    $meta = array_filter([
        __('Account') => $filteredAccount ? "{$filteredAccount->code} - {$filteredAccount->name}" : null,
        LedgerParty::types()[$partyType] ?? __('Party') => $filteredParty ?? ($partyType ? __('All') : null),
        __('Cost Center') => $filteredCostCenter?->name,
        __('Period') => $filters['from_date'] . ' ' . __('to') . ' ' . $filters['to_date'],
        __('Status') => $filters['status'] === 'all' ? __('All Entries') : __('Posted Only'),
        __('Printed At') => $printedAt->format('Y-m-d H:i'),
    ]);
@endphp
<div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 4px 18px; font-size: 11px; margin-top: 4px;">
    @foreach($meta as $label => $value)
        <span><strong>{{ $label }}:</strong> {{ $value }}</span>
    @endforeach
</div>
