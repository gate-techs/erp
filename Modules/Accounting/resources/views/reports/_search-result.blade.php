{{-- What a server search found: count, is_truncated and, for lines, their debit and credit. --}}
@if($result ?? null)
    {{ __('Search results: :count', ['count' => number_format($result['count'])]) }}
    @isset($result['debit'])
        — {{ __('Debit') }}: {{ number_format($result['debit'], 3) }} — {{ __('Credit') }}: {{ number_format($result['credit'], 3) }}
    @endisset
    @if($result['is_truncated'])
        — {{ __('Only the first results are shown. Add a word or choose a shorter period.') }}
    @endif
@endif
