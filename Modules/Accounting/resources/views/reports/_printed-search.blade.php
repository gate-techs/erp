{{-- Words a printed report was searched for --}}
@if(request()->filled('search'))
    <div style="margin: 8px 0; padding: 6px 10px; background: #f1f5f9; border-radius: 4px; font-size: 11px;">
        <strong>{{ __('Search') }}:</strong> {{ request('search') }}
        @include('accounting::reports._search-result')
    </div>
@endif
