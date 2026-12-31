@extends('layouts/contentNavbarLayout')

@section('title', __('Detailed Account Statement') . ' - ' . config('variables.templateName'))

@section('page-style')
    @include('accounting::reports.ledger._styles')
@endsection

@section('content')
    @include('accounting::reports.ledger._page', ['report' => 'account-statement', 'title' => __('Detailed Account Statement'), 'filtersTitle' => __('Filter Account Statement')])
@endsection

@section('page-script')
    @foreach(['report-live.js', 'ledger-report.js'] as $script)
        <script src="{{ asset("assets/js/{$script}") }}?v={{ filemtime(public_path("assets/js/{$script}")) }}"></script>
    @endforeach
@endsection
