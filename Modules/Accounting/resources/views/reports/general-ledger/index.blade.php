@extends('layouts/contentNavbarLayout')

@section('title', __('General Ledger') . ' - ' . config('variables.templateName'))

@section('page-style')
    @include('accounting::reports.ledger._styles')
@endsection

@section('content')
    @include('accounting::reports.ledger._page', ['report' => 'general-ledger', 'title' => __('General Ledger'), 'filtersTitle' => __('Filter General Ledger')])
@endsection

@section('page-script')
    @foreach(['report-live.js', 'ledger-report.js'] as $script)
        <script src="{{ asset("assets/js/{$script}") }}?v={{ filemtime(public_path("assets/js/{$script}")) }}"></script>
    @endforeach
@endsection
