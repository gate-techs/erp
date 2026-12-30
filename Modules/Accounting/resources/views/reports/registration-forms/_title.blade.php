{{-- Single-row DataTable-styled sortable column header --}}
@php
    [$colLabel, $colType, $colGroup] = $columns[$key];
    $fullLabel = $colGroup !== '' ? $colGroup . ' - ' . $colLabel : $colLabel;
    $isSorted = $filters['sort'] === $key;
    $sortClass = $isSorted
        ? ($filters['direction'] === 'desc' ? 'sorting sorting_desc' : 'sorting sorting_asc')
        : 'sorting';
    $alignClass = in_array($colType, ['money', 'percent'], true)
        ? 'text-end'
        : ($colType === 'status' ? 'text-center' : '');
@endphp
<th class="{{ $sortClass }} {{ $alignClass }} cursor-pointer"
    data-live-sort="{{ $key }}"
    aria-sort="{{ ! $isSorted ? 'none' : ($filters['direction'] === 'desc' ? 'descending' : 'ascending') }}">
    {{ $fullLabel }}
</th>
