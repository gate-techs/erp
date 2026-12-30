{{--
    Search field of a report, the last field of its filters form. By default it filters the rows of the page as
    the user types; with "server" it goes with the filters, for the reports whose page does not hold every line.
    "result" is then what was found: count, is_truncated and, for lines, their debit and credit.
    "submit" adds the button of the form, for the forms that are not sent on every change.
--}}
@props(['server' => false, 'submit' => false, 'result' => null, 'placeholder' => null])

<div {{ $attributes->class('col-12 col-md') }} style="min-width: min(100%, 320px);"
     data-report-search="{{ $server ? 'server' : 'page' }}"
     data-found="{{ __('Search results: :count') }}"
     data-no-match="{{ __('Nothing here matches the search.') }}">
    <div class="d-flex justify-content-between gap-3">
        <label class="form-label small fw-semibold text-heading mb-1" for="reportSearch">{{ __('Search in the report') }}</label>
        <span class="small fw-semibold text-primary" data-search-result aria-live="polite">@include('accounting::reports._search-result')</span>
    </div>
    <div class="d-flex gap-2">
        <div class="input-group">
            <span class="input-group-text"><i class="bx bx-search"></i></span>
            <input type="text" name="search" id="reportSearch" class="form-control" maxlength="191" autocomplete="off"
                   value="{{ request('search') }}"
                   placeholder="{{ $placeholder ?? ($server ? __('Entry number, description, reference, amount... then Enter') : __('Search for anything in the report...')) }}">
            <button type="button" class="btn btn-outline-secondary" data-search-clear aria-label="{{ __('Clear search') }}" @if(!request()->filled('search')) hidden @endif>
                <i class="bx bx-x"></i>
            </button>
        </div>
        @if($submit)
            <button type="submit" class="btn btn-primary text-nowrap px-4">{{ __('Search') }}</button>
        @endif
    </div>
</div>

@once
    @push('scripts')
        <script src="{{ asset('assets/js/report-search.js') }}?v={{ filemtime(public_path('assets/js/report-search.js')) }}" defer></script>
    @endpush
@endonce
