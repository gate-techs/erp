{{-- The cost center filter of a list: $costCenters, $filters --}}
<div class="col-12 col-sm-6 col-md-3">
    <label class="form-label fw-semibold text-heading small mb-1" for="filter_cost_center_id">{{ __('Cost Center') }}</label>
    @include('accounting::cost-centers._select', [
        'id' => 'filter_cost_center_id',
        'selected' => $filters['cost_center_id'],
        'emptyLabel' => __('All Cost Centers'),
    ])
</div>
