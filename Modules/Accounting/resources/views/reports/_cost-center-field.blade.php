{{-- Cost center filter of a report: $costCenters (or $filterOptions), $columnClass --}}
<div class="{{ $columnClass }}">
    <label class="form-label small fw-semibold" for="filter_cost_center_id">{{ __('Cost Center') }}</label>
    @include('accounting::cost-centers._select', [
        'id' => 'filter_cost_center_id',
        'costCenters' => $costCenters ?? $filterOptions['costCenters'],
        'selected' => request('cost_center_id'),
        'emptyLabel' => __('All Cost Centers'),
    ])
</div>
