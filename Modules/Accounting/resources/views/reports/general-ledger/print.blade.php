@extends('settings::layouts.printable')

@section('title', __('General Ledger'))
@section('report_title', __('General Ledger'))

@section('report_meta')
    @include('accounting::reports.ledger._printed-meta')
@endsection

@section('content')
    @include('accounting::reports._printed-search', ['result' => $search_result])
    @include('accounting::reports.ledger._printed-table')
@endsection
