{{-- Words a printed report was searched for. Without "result" the page filters its own rows, like the report page does. --}}
@if(request()->filled('search'))
    <div style="margin: 8px 0; padding: 6px 10px; background: #f1f5f9; border-radius: 4px; font-size: 11px;"
         @if(empty($result)) data-printed-search="{{ request('search') }}" data-no-match="{{ __('Nothing here matches the search.') }}" @endif>
        <strong>{{ __('Search') }}:</strong> {{ request('search') }}
        @include('accounting::reports._search-result')
        @if(empty($result) || isset($result['debit']))
            <span style="color: #64748b;">({{ __('The totals are those of the whole report.') }})</span>
        @endif
    </div>

    @if(empty($result))
        @push('scripts')
            <script src="{{ asset('assets/js/report-search.js') }}?v={{ filemtime(public_path('assets/js/report-search.js')) }}"></script>
        @endpush
    @endif
@endif
