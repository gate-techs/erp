@extends('settings::layouts.printable')

@php($title = match ($partyType) {
    'student' => __('Student account statement'),
    'supplier' => __('Supplier account statement'),
    'employee' => __('Employee account statement'),
    'customer' => __('Customer account statement'),
    default => __('Detailed Account Statement'),
})
@section('title', $title)
@section('report_title', $title)

@section('report_meta')
    @include('accounting::reports.ledger._printed-meta')
@endsection

@section('content')
    @if($summary)
        @include('accounting::reports._printed-search', ['result' => $search_result])

        <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 12px;">
            @foreach([
                __('Opening Balance') => $summary['opening'],
                __('Debit') => null,
                __('Credit') => null,
                __('Closing Balance') => $summary['closing'],
            ] as $label => $balance)
                <div style="border: 1px solid #cbd5e1; border-radius: 4px; padding: 6px 10px; background: #f8fafc;">
                    <div style="font-size: 10px; color: #64748b;">{{ $label }}</div>
                    <strong style="font-size: 13px;">
                        @if($balance === null)
                            {{ number_format($summary[$loop->index === 1 ? 'debit' : 'credit'], 3) }}
                        @else
                            {{ number_format(abs($balance), 3) }}
                            <small>{{ \Modules\Accounting\Support\LedgerColumns::side($balance, $summary['is_debit_normal']) }}</small>
                        @endif
                    </strong>
                </div>
            @endforeach
        </div>

        @include('accounting::reports.ledger._printed-table')

        <div style="margin-top: 30px; display: flex; justify-content: space-between; font-size: 11px; padding: 0 20px;">
            @foreach([__('Prepared By'), __('Audited By'), __('Financial Approval')] as $signature)
                <div style="text-align: center;">
                    <p style="margin-bottom: 40px; font-weight: 600;">{{ $signature }}</p>
                    <p>..................................</p>
                </div>
            @endforeach
        </div>
    @else
        <p style="text-align: center; color: #64748b;">{{ __('Choose an account or a party to see its statement.') }}</p>
    @endif
@endsection
