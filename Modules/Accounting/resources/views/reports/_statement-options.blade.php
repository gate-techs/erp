{{-- What the columns of a financial statement are. $isBalances: it shows balances, which build up unless asked otherwise. --}}
@php
    $columnChoices = [
        'month' => __('By month'),
        'quarter' => __('By quarter'),
        'year' => __('Yearly (every fiscal year)'),
        'cost_center' => __('A column for each cost center'),
    ];
    $isByPeriod = in_array(request('columns'), ['month', 'quarter', 'year'], true);
    $basis = request('basis', $isBalances ? 'cumulative' : 'separate');
@endphp
<div class="col-12 col-sm-6 col-md-3">
    <label class="form-label fw-semibold text-heading small mb-1" for="filter_columns">{{ __('Report columns') }}</label>
    <select id="filter_columns" name="columns" class="form-select select2" data-control="select2" data-placeholder="{{ __('One total column') }}" data-allow-clear="true">
        <option value="">{{ __('One total column') }}</option>
        @foreach($columnChoices as $value => $label)
            <option value="{{ $value }}" @selected(request('columns') === $value)>{{ $label }}</option>
        @endforeach
    </select>
</div>
@if($isByPeriod)
    <div class="col-12 col-sm-6 col-md-3">
        <label class="form-label fw-semibold text-heading small mb-1" for="filter_basis">{{ __('Period amounts') }}</label>
        <select id="filter_basis" name="basis" class="form-select select2" data-control="select2" data-allow-clear="false">
            <option value="separate" @selected($basis === 'separate')>{{ __('Each period alone') }}</option>
            <option value="cumulative" @selected($basis === 'cumulative')>{{ __('Cumulative') }}</option>
        </select>
    </div>
@endif
<div class="col-12 col-sm-6 col-md-3">
    <label class="form-label fw-semibold text-heading small mb-2 d-block">{{ __('Comparison') }}</label>
    <div class="form-check form-switch pt-1">
        <input class="form-check-input cursor-pointer" type="checkbox" name="compare" id="filter_compare" value="previous_year" @checked(request('compare') === 'previous_year' && request('columns') !== 'year') @disabled(request('columns') === 'year')>
        <label class="form-check-label fw-semibold text-heading small cursor-pointer" for="filter_compare">{{ __('Compare with the previous year') }}</label>
    </div>
</div>

@push('scripts')
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        window.jQuery('#filter_columns, #filter_basis, #filter_compare').on('change', function () {
            this.form.requestSubmit();
        });
    });
    </script>
@endpush
