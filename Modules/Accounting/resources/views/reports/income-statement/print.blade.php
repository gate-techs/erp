@extends('settings::layouts.printable')

@section('title', __('Income Statement'))
@section('report_title', __('Income Statement'))

@section('report_meta')
    <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; font-size: 11px; margin-top: 4px;">
        <span><strong>{{ __('Period:') }}</strong> {{ $filters['from_date'] }} {{ __('to') }} {{ $filters['to_date'] }}</span>
        <span>•</span>
        <span><strong>{{ __('Status:') }}</strong> {{ $filters['status'] === 'all' ? __('All Entries') : __('Posted Only') }}</span>
        <span>•</span>
        <span><strong>{{ __('Display Scope:') }}</strong> {{ $filters['hide_zero'] ? __('Active Accounts Only') : __('All Accounts (Including Zero)') }}</span>
        <span>•</span>
        @if($filteredCostCenter)
            <span><strong>{{ __('Cost Center') }}:</strong> {{ $filteredCostCenter->name }}</span>
            <span>•</span>
        @endif
        <span><strong>{{ __('Printed At:') }}</strong> {{ $printedAt->format('Y-m-d H:i') }}</span>
    </div>
@endsection

@section('content')
    @include('accounting::reports._statement-printed')

    <!-- Signatures Block -->
    <div style="display: flex; justify-content: space-between; margin-top: 40px; padding: 0 30px; font-size: 11px;">
        <div style="text-align: center;">
            <div style="font-weight: bold; margin-bottom: 35px;">{{ __('Responsible Accountant') }}</div>
            <div style="border-top: 1px dashed #94a3b8; width: 140px; margin: 0 auto; padding-top: 4px; color: #64748b;">{{ __('Signature') }}</div>
        </div>
        <div style="text-align: center;">
            <div style="font-weight: bold; margin-bottom: 35px;">{{ __('Internal Auditor') }}</div>
            <div style="border-top: 1px dashed #94a3b8; width: 140px; margin: 0 auto; padding-top: 4px; color: #64748b;">{{ __('Signature') }}</div>
        </div>
        <div style="text-align: center;">
            <div style="font-weight: bold; margin-bottom: 35px;">{{ __('Financial Manager') }}</div>
            <div style="border-top: 1px dashed #94a3b8; width: 140px; margin: 0 auto; padding-top: 4px; color: #64748b;">{{ __('Approval') }}</div>
        </div>
    </div>
@endsection
