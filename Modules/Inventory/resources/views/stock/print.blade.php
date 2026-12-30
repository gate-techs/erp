@extends('settings::layouts.printable')

@php
    $isCount = $document->isCount();
    $qty = fn ($value) => $value === null ? '' : number_format((float) $value, 3);
    $details = array_filter([
        __('Date') => $document->document_date->format('Y-m-d'),
        __('Status') => $document->isDraft() ? __('Draft') : __('Posted'),
        ($document->to_warehouse_id ? __('From Warehouse') : __('Warehouse')) => $document->warehouse->name,
        __('To Warehouse') => $document->toWarehouse?->name,
        __('Issue Reason') => $document->issueReason?->name,
        __('Received By') => $document->recipient,
        __('Cost Center') => $document->costCenter?->name,
        __('Journal Entry') => $document->journalEntry?->entry_number,
    ]);
@endphp

@section('title', $document->type_label . ' ' . $document->number)
@section('report_title', $document->type_label . ' - ' . $document->number)
@section('report_meta')
    {{ $document->entity?->name }}
@endsection

@push('styles')
    <style>
        .stock-details { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 24px; font-size: 11px; }
        .stock-details div { display: flex; gap: 8px; border-bottom: 1px dotted #cbd5e1; padding: 3px 0; }
        .stock-details span { color: #64748b; min-width: 105px; }
        .report-table tr { break-inside: avoid; }
        .stock-signatures { display: flex; justify-content: space-between; margin-top: 40px; font-size: 11px; break-inside: avoid; }
        .stock-signatures div { width: 28%; border-top: 1px solid #94a3b8; padding-top: 6px; text-align: center; }
    </style>
@endpush

@section('content')
    <div class="stock-details">
        @foreach($details as $label => $text)
            <div><span>{{ $label }}</span><strong>{{ $text }}</strong></div>
        @endforeach
    </div>

    <table class="report-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 32px;">#</th>
                <th style="width: 120px;">{{ __('Item Code') }}</th>
                <th>{{ __('Item') }}</th>
                <th style="width: 60px;">{{ __('Unit') }}</th>
                @if($isCount)
                    <th class="text-end" style="width: 80px;">{{ __('Recorded Stock') }}</th>
                    <th class="text-end" style="width: 90px;">{{ __('Counted Quantity') }}</th>
                    <th class="text-end" style="width: 70px;">{{ __('Difference') }}</th>
                @else
                    <th class="text-end" style="width: 80px;">{{ __('Quantity') }}</th>
                @endif
                @unless($document->isDraft())
                    <th class="text-end" style="width: 80px;">{{ $isCount ? __('Value of the Difference') : __('Cost') }}</th>
                @endunless
            </tr>
        </thead>
        <tbody>
            @foreach($document->lines as $line)
                <tr>
                    <td class="text-center">{{ $loop->iteration }}</td>
                    <td>{{ $line->item->code }}</td>
                    <td>{{ $line->item->name }}@if($line->notes) <small>({{ $line->notes }})</small>@endif</td>
                    <td>{{ $line->item->unit?->name }}</td>
                    @if($isCount)
                        <td class="text-end">{{ $qty($line->system_quantity) }}</td>
                        <td class="text-end">{{ $qty($line->counted_quantity) }}</td>
                    @endif
                    <td class="text-end">{{ $qty($line->quantity) }}</td>
                    @unless($document->isDraft())
                        <td class="text-end">{{ $qty($line->amount) }}</td>
                    @endunless
                </tr>
            @endforeach
        </tbody>
        @unless($document->isDraft())
            <tfoot>
                <tr><td colspan="{{ $isCount ? 7 : 5 }}"><strong>{{ __('Total') }}</strong></td><td class="text-end"><strong>{{ $qty($document->total_amount) }}</strong></td></tr>
            </tfoot>
        @endunless
    </table>

    @if($document->notes)
        <p style="font-size: 11px;">{{ __('Notes') }}: {{ $document->notes }}</p>
    @endif

    <div class="stock-signatures">
        <div>{{ __('Storekeeper') }}</div>
        <div>{{ $isCount ? __('Count Committee') : __('Received By') }}</div>
        <div>{{ __('Accountant') }}</div>
    </div>
@endsection
