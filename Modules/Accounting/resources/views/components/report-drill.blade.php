{{-- Makes the amounts of the rows and cells marked data-drill="address" open what is behind them. --}}
@push('scripts')
    <script src="{{ asset('assets/js/report-drill.js') }}?v={{ filemtime(public_path('assets/js/report-drill.js')) }}" defer></script>
@endpush
