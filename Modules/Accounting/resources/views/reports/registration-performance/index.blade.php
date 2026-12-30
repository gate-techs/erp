@extends('layouts/contentNavbarLayout')

@section('title', __('Registration performance') . ' - ' . config('variables.templateName'))

@section('page-style')
    @include('accounting::reports.registration-performance._styles')
@endsection

@section('content')
<div class="rp">
    <form method="GET" action="{{ url()->current() }}" class="rp-bar" data-live-report="#rpResults"
          data-error="{{ __('The report could not be loaded. Check the connection and try again.') }}">
        <div class="rp-brand">
            <h1>{{ __('Registration follow-up board') }}
                <span class="spinner-border spinner-border-sm ms-2" role="status" data-live-loading hidden><span class="visually-hidden">{{ __('Loading...') }}</span></span>
            </h1>
            <p>{{ config('variables.templateName') }}</p>
        </div>

        @if($asOf)
            <span class="rp-meta">{{ __('Data until') }} <b dir="ltr">{{ $asOf }}</b></span>
        @endif

        <div class="rp-field">
            <label class="visually-hidden" for="filter_year">{{ __('Academic year') }}</label>
            <select id="filter_year" name="year" class="form-select select2" data-control="select2" data-minimum-results-for-search="Infinity">
                @foreach($years as $year)
                    <option value="{{ $year }}" @selected($filters['year'] === $year)>{{ $year }}</option>
                @endforeach
            </select>
        </div>

        <div class="rp-field rp-field-wide">
            <label class="visually-hidden" for="filter_branch">{{ __('Branch') }}</label>
            <select id="filter_branch" name="branch" class="form-select select2" data-control="select2">
                <option value="">{{ __('All Branches') }} ({{ $allBranches->count() }})</option>
                @if(count($regionOptions) > 1)
                    <optgroup label="{{ __('Regions') }}">
                        @foreach($regionOptions as $region => $name)
                            <option value="region-{{ $region }}" @selected($filters['region'] === $region)>{{ $name }}</option>
                        @endforeach
                    </optgroup>
                @endif
                <optgroup label="{{ __('Branches') }}">
                    @foreach($allBranches as $branch)
                        <option value="{{ $branch['id'] }}" @selected($filters['branch_id'] === $branch['id'])>{{ $branch['name'] }}</option>
                    @endforeach
                </optgroup>
            </select>
        </div>

        @can('accounting.reports.registration-performance.targets')
            <button type="button" class="btn btn-label-primary" data-bs-toggle="modal" data-bs-target="#rpTargets"><i class="bx bx-target-lock me-1"></i> {{ __('Targets') }}</button>
        @endcan
        <button type="button" class="btn btn-label-secondary" onclick="window.print()"><i class="bx bx-printer me-1"></i> {{ __('Print') }}</button>
    </form>

    @if($errors->any())
        <div class="alert alert-danger mt-3 mb-0" role="alert">{{ $errors->first() }}</div>
    @endif

    <div id="rpResults">
        @include('accounting::reports.registration-performance._results')
    </div>
</div>
@endsection

@section('page-script')
<script src="{{ asset('assets/js/report-live.js') }}?v={{ filemtime(public_path('assets/js/report-live.js')) }}"></script>
<script>
// The figures count up to their value, as they are loaded
document.addEventListener('DOMContentLoaded', function () {
    const results = document.getElementById('rpResults');
    const DURATION = 900;

    function countUp() {
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        results.querySelectorAll('[data-count]').forEach(function (figure) {
            const text = figure.textContent;
            const value = Number(figure.dataset.count);
            const decimals = Number(figure.dataset.decimals || 0);
            const suffix = figure.dataset.suffix || '';
            const start = performance.now();
            requestAnimationFrame(function step(now) {
                const progress = Math.min(1, Math.max(0, now - start) / DURATION);
                const shown = value * (1 - Math.pow(1 - progress, 4));
                // Ends on the text of the server, whatever the rounding
                figure.textContent = progress < 1
                    ? shown.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals }) + suffix
                    : text;
                if (progress < 1) requestAnimationFrame(step);
            });
        });
    }

    countUp();
    window.jQuery(results).on('report:loaded', countUp);
});
</script>
@endsection
