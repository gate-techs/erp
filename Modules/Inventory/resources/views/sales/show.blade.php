@extends('layouts/contentNavbarLayout')

@php
    $isDraft = $invoice->isDraft();
    $isPosted = $invoice->status === 'posted';
    $isOld = !$isDraft && !$invoice->posted_at;
    $money = fn ($value) => number_format((float) $value, 3);
    $rest = max(0, round($invoice->total_amount - $invoice->paid_amount, 3));
    $cost = $plan['cost'] ?? (float) $invoice->cost_amount;
    $details = array_filter([
        __('Customer') => $invoice->customer_name,
        __('Date') => $invoice->invoice_date->toDateString(),
        __('Warehouse') => $invoice->warehouse?->name,
        __('Cost Center') => $invoice->costCenter?->name,
        __('Created By') => $invoice->creator?->name,
        __('Posted By') => $invoice->poster ? $invoice->poster->name . ' — ' . $invoice->posted_at?->format('Y-m-d H:i') : null,
        __('Notes') => $invoice->notes,
    ]);
    $figures = array_filter([
        [__('Total'), $invoice->total_amount, 'primary'],
        $isPosted ? [__('Paid Amount'), $invoice->paid_amount, 'success'] : null,
        $isPosted ? [__('Remaining'), $rest, $rest > 0 ? 'danger' : 'success'] : null,
        $cost ? [__('Cost of what was sold'), $cost, 'secondary'] : null,
    ]);
@endphp

@section('title', __('Sales Invoice') . ' ' . $invoice->invoice_number)

@section('content')
<x-inventory::stock-header :title="__('Sales Invoice') . ' ' . $invoice->invoice_number" icon="bx-receipt" :trail="[__('Sales Invoices') => route('inventory.sales.index')]">
    <x-slot:badge>@include('inventory::sales._status')</x-slot:badge>
    @if($isDraft)
        @can('inventory.sales.create')
            <form method="POST" action="{{ route('inventory.sales.destroy', $invoice->id) }}" class="m-0" onsubmit="return confirm(@js(__('Delete this draft?')))">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-outline-danger"><i class="icon-base bx bx-trash me-1"></i> {{ __('Delete') }}</button>
            </form>
            <a href="{{ route('inventory.sales.edit', $invoice->id) }}" class="btn btn-outline-primary"><i class="icon-base bx bx-edit-alt me-1"></i> {{ __('Edit') }}</a>
        @endcan
        @can('inventory.sales.post')
            <form method="POST" action="{{ route('inventory.sales.post', $invoice->id) }}" class="m-0" onsubmit="this.querySelector('button').disabled = true">
                @csrf
                <button type="submit" class="btn btn-success" @disabled($plan['errors'])><i class="icon-base bx bx-check-double me-1"></i> {{ __('Review and post') }}</button>
            </form>
        @endcan
    @elseif($isPosted)
        @if($rest > 0)
            @can('accounting.receipt-vouchers.create')
                <a href="{{ route('accounting.receipt-vouchers.create', ['entity_id' => $invoice->entity_id, 'sales_invoice_id' => $invoice->id]) }}" class="btn btn-success"><i class="icon-base bx bx-import me-1"></i> {{ __('Collect with a receipt voucher') }}</a>
            @endcan
        @endif
        @can('inventory.sales.cancel')
            <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelSale"><i class="icon-base bx bx-undo me-1"></i> {{ __('Cancel the invoice') }}</button>
        @endcan
    @endif
    <x-accounting::report-print-button route="inventory.sales.print" :parameters="['id' => $invoice->id]" :templates="$printTemplates" :label="__('Print')" permission="inventory.sales.view" />
</x-inventory::stock-header>

@if($isDraft && $plan['errors'])
    <div class="alert alert-warning mb-4" role="alert">
        <div class="fw-semibold mb-1">{{ __('It cannot be posted yet:') }}</div>
        <ul class="mb-0 ps-3">@foreach(array_slice($plan['errors'], 0, 15) as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@elseif($isDraft)
    <div class="alert alert-info mb-4" role="status">{{ __('This is a draft: the stock and the books change when you post it. The figures below are what posting it now gives.') }}</div>
@elseif($isOld)
    <div class="alert alert-secondary mb-4" role="status">{{ __('This invoice is from the old books, which have its income accounts and amounts but not its items and quantities.') }}</div>
@endif

<div class="row g-3 mb-4">
    @foreach($figures as [$label, $amount, $color])
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm border-0 h-100"><div class="card-body py-3">
                <div class="text-muted small">{{ $label }}</div>
                <div class="h4 fw-bold mb-0 text-{{ $color }}"><span dir="ltr">{{ $money($amount) }}</span></div>
            </div></div>
        </div>
    @endforeach
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-body"><div class="row g-3">
        @foreach($details as $label => $text)
            <div class="col-6 col-lg-3"><small class="text-muted d-block">{{ $label }}</small><span class="fw-semibold" style="overflow-wrap: anywhere;">{{ $text }}</span></div>
        @endforeach
        @if($invoice->journalEntry)
            <div class="col-6 col-lg-3">
                <small class="text-muted d-block">{{ __('Journal Entry') }}</small>
                @can('accounting.journal-entries.view')
                    <a href="{{ route('accounting.journal-entries.show', $invoice->journal_entry_id) }}" class="fw-semibold"><span dir="ltr">{{ $invoice->journalEntry->entry_number }}</span></a>
                @else
                    <span class="fw-semibold" dir="ltr">{{ $invoice->journalEntry->entry_number }}</span>
                @endcan
            </div>
        @endif
    </div></div>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header border-bottom py-3"><h6 class="mb-0 fw-bold">{{ $isOld ? __('Income accounts') : __('Items') }} ({{ $invoice->lines->count() }})</h6></div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr>
                <th>#</th>
                <th>{{ $isOld ? __('Income account') : __('Item') }}</th>
                @unless($isOld)
                    <th>{{ __('Income account') }}</th>
                    <th class="text-end">{{ __('Quantity') }}</th>
                    <th class="text-end">{{ __('Price') }}</th>
                @endunless
                <th class="text-end">{{ __('Total') }}</th>
            </tr></thead>
            <tbody>
                @foreach($invoice->lines as $line)
                    <tr>
                        <td class="text-muted">{{ $loop->iteration }}</td>
                        <td>{{ $line->title }}@if($line->item)<small class="text-muted font-monospace d-block">{{ $line->item->code }}</small>@endif</td>
                        @unless($isOld)
                            <td>{{ $line->incomeAccount?->name ?? __('From the settings') }}</td>
                            <td class="text-end"><span dir="ltr">{{ $money($line->quantity) }}</span> <small class="text-muted">{{ $line->item?->unit?->name }}</small></td>
                            <td class="text-end"><span dir="ltr">{{ $money($line->unit_price) }}</span></td>
                        @endunless
                        <td class="text-end fw-semibold"><span dir="ltr">{{ $money($line->line_total) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@if($invoice->receipts->isNotEmpty())
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header border-bottom py-3"><h6 class="mb-0 fw-bold">{{ __('Receipt vouchers') }}</h6></div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th>{{ __('Voucher number') }}</th><th>{{ __('Date') }}</th><th class="text-end">{{ __('Amount') }}</th></tr></thead>
                <tbody>
                    @foreach($invoice->receipts as $receipt)
                        <tr>
                            <td><span dir="ltr">
                                @can('accounting.receipt-vouchers.view')
                                    <a href="{{ route('accounting.receipt-vouchers.show', $receipt->journal_entry_id) }}" class="fw-semibold">{{ $receipt->journalEntry?->entry_number }}</a>
                                @else
                                    {{ $receipt->journalEntry?->entry_number }}
                                @endcan
                            </span></td>
                            <td><span dir="ltr">{{ $receipt->journalEntry?->entry_date->toDateString() }}</span></td>
                            <td class="text-end fw-semibold"><span dir="ltr">{{ $money($receipt->amount) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@if($isDraft && $plan['entry'])
    <div class="card shadow-sm border-0">
        <div class="card-header border-bottom py-3"><h6 class="mb-0 fw-bold">{{ __('Journal Entry Preview') }}</h6></div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th>{{ __('Account') }}</th><th class="text-end">{{ __('Debit') }}</th><th class="text-end">{{ __('Credit') }}</th></tr></thead>
                <tbody>
                    @foreach($plan['entry'] as $row)
                        <tr>
                            <td>{{ $accounts[$row['account_id']] ?? '—' }}</td>
                            <td class="text-end"><span dir="ltr">{{ $row['debit'] ? $money($row['debit']) : '—' }}</span></td>
                            <td class="text-end"><span dir="ltr">{{ $row['credit'] ? $money($row['credit']) : '—' }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@if($isPosted)
    @can('inventory.sales.cancel')
        <div class="modal fade" id="cancelSale" tabindex="-1" aria-labelledby="cancelSaleTitle" aria-hidden="true">
            <div class="modal-dialog">
                <form method="POST" action="{{ route('inventory.sales.cancel', $invoice->id) }}" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="cancelSaleTitle">{{ __('Cancel the invoice') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted">{{ __('A reversing entry is made, and the items go back to the stock. Its receipts must be cancelled first.') }}</p>
                        <label class="form-label" for="cancel_date">{{ __('Date') }}</label>
                        <input type="date" id="cancel_date" name="entry_date" class="form-control mb-3" min="{{ $invoice->invoice_date->toDateString() }}" value="{{ max(today()->toDateString(), $invoice->invoice_date->toDateString()) }}" required>
                        <label class="form-label" for="cancel_reason">{{ __('Reason') }}</label>
                        <textarea id="cancel_reason" name="reason" class="form-control" rows="2" maxlength="255" required></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
                        <button type="submit" class="btn btn-danger">{{ __('Cancel the invoice') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan
@endif
@endsection
