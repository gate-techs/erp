@extends('layouts/contentNavbarLayout')

@php
    $isCount = $document->isCount();
    $isDraft = $document->isDraft();
    $qty = fn ($value) => $value === null ? '—' : number_format((float) $value, 3);
    // A draft shows what posting it would give
    $result = fn ($line, string $field) => $isDraft ? ($plan['lines'][$line->id][$field] ?? null) : $line->{$field};
    $total = $isDraft ? $plan['total'] : $document->total_amount;
    $details = array_filter([
        __('Date') => $document->document_date->format('Y-m-d'),
        ($document->to_warehouse_id ? __('From Warehouse') : __('Warehouse')) => $document->warehouse->name,
        __('To Warehouse') => $document->toWarehouse?->name,
        __('Issue Reason') => $document->issueReason?->name,
        __('Received By') => $document->recipient,
        __('Cost Center') => $document->costCenter?->name,
        __('Created By') => $document->creator?->name,
        __('Posted By') => $document->poster ? $document->poster->name . ' — ' . $document->posted_at?->format('Y-m-d H:i') : null,
        __('Notes') => $document->notes,
    ]);
@endphp

@section('title', $document->number . ' - ' . $document->type_label)

@section('content')
<x-inventory::stock-header :title="$document->type_label . ' ' . $document->number" :icon="$isCount ? 'bx-list-check' : ($document->to_warehouse_id ? 'bx-transfer' : 'bx-export')" :trail="[($isCount ? __('Stock Counts') : __('Issue and Transfer')) => route($screen . '.index')]">
    <x-slot:badge><span class="badge fs-6 bg-label-{{ $isDraft ? 'dark' : 'success' }}">{{ $isDraft ? __('Draft') : __('Posted') }}</span></x-slot:badge>
    <a href="{{ route($screen . '.index', ['entity_id' => $document->entity_id]) }}" class="btn btn-outline-secondary"><i class="icon-base bx bx-arrow-back me-1"></i> {{ __('Back') }}</a>
    @if($isDraft)
        @can($screen . '.create')
            <form method="POST" action="{{ route($screen . '.destroy', $document->id) }}" class="m-0" onsubmit="return confirm(@js(__('Delete this draft?')))">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-outline-danger"><i class="icon-base bx bx-trash me-1"></i> {{ __('Delete') }}</button>
            </form>
            <a href="{{ route($screen . '.edit', $document->id) }}" class="btn btn-outline-primary"><i class="icon-base bx bx-edit-alt me-1"></i> {{ __('Edit') }}</a>
        @endcan
        @can($screen . '.post')
            <form method="POST" action="{{ route($screen . '.post', $document->id) }}" class="m-0" onsubmit="return confirm(@js(__('Post this document? It cannot be changed or deleted after that.')))">
                @csrf
                <button type="submit" class="btn btn-success" @disabled($plan['errors'])><i class="icon-base bx bx-check-double me-1"></i> {{ __('Post') }}</button>
            </form>
        @endcan
    @endif
    <x-accounting::report-print-button :route="$screen . '.print'" :parameters="['document' => $document->id]" :templates="$printTemplates" :label="__('Print')" :permission="$screen . '.view'" />
</x-inventory::stock-header>

@if($isDraft && $plan['errors'])
    <div class="alert alert-warning mb-4" role="alert">
        <div class="fw-semibold mb-1">{{ __('It cannot be posted yet:') }}</div>
        <ul class="mb-0 ps-3">
            @foreach(array_slice($plan['errors'], 0, 15) as $error)<li>{{ $error }}</li>@endforeach
            @if(count($plan['errors']) > 15)<li>{{ __('and :count more', ['count' => count($plan['errors']) - 15]) }}</li>@endif
        </ul>
        @canany(['accounting.posting-rules.view', 'inventory.stock-settings.view'])
            <div class="mt-2 small">
                @can('accounting.posting-rules.view')<a href="{{ route('accounting.posting-rules.index', ['entity_id' => $document->entity_id]) }}" class="alert-link me-3">{{ __('Account Routing Settings') }}</a>@endcan
                @can('inventory.stock-settings.view')<a href="{{ route('inventory.stock-settings.edit', ['entity_id' => $document->entity_id]) }}" class="alert-link">{{ __('Inventory Settings') }}</a>@endcan
            </div>
        @endcanany
    </div>
@elseif($isDraft)
    <div class="alert alert-info mb-4" role="alert">{{ __('This is a draft: the stock and the books change when you post it. The figures below are what posting it now gives.') }}</div>
@endif

<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <div class="row g-3">
            @foreach($details as $label => $text)
                <div class="col-6 col-lg-3"><small class="text-muted d-block">{{ $label }}</small><span class="fw-semibold">{{ $text }}</span></div>
            @endforeach
            @if($document->journalEntry)
                <div class="col-6 col-lg-3">
                    <small class="text-muted d-block">{{ __('Journal Entry') }}</small>
                    @can('accounting.journal-entries.view')
                        <a href="{{ route('accounting.journal-entries.show', $document->journal_entry_id) }}" class="fw-semibold font-monospace">{{ $document->journalEntry->entry_number }}</a>
                    @else
                        <span class="fw-semibold font-monospace">{{ $document->journalEntry->entry_number }}</span>
                    @endcan
                </div>
            @endif
            @if($bookValue !== null)
                <div class="col-6 col-lg-3">
                    <small class="text-muted d-block">{{ __('Balance of the warehouse account in the books') }}</small>
                    <span class="fw-semibold">{{ $qty($bookValue) }}</span>
                    <small class="text-muted">({{ __('counted') }}: {{ $qty($document->lines->sum(fn ($line) => (float) $line->counted_quantity * (float) ($result($line, 'unit_cost') ?? $line->unit_cost))) }})</small>
                </div>
            @endif
        </div>
    </div>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header border-bottom py-3"><h6 class="mb-0 fw-bold">{{ __('Items') }} ({{ $document->lines->count() }})</h6></div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead>
                <tr>
                    <th>#</th>
                    <th>{{ __('Item') }}</th>
                    <th>{{ __('Unit') }}</th>
                    @if($isCount)
                        <th class="text-end">{{ __('Recorded Stock') }}</th>
                        <th class="text-end">{{ __('Counted Quantity') }}</th>
                        <th class="text-end">{{ __('Difference') }}</th>
                    @else
                        <th class="text-end">{{ __('Quantity') }}</th>
                    @endif
                    <th class="text-end">{{ __('Unit Cost') }}</th>
                    <th class="text-end">{{ $isCount ? __('Value of the Difference') : __('Cost') }}</th>
                    <th>{{ __('Notes') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($document->lines as $line)
                    <tr>
                        <td class="text-muted">{{ $loop->iteration }}</td>
                        <td>{{ $line->item->name }} <small class="text-muted font-monospace d-block">{{ $line->item->code }}</small></td>
                        <td>{{ $line->item->unit?->name }}</td>
                        @if($isCount)
                            <td class="text-end">{{ $qty($line->system_quantity) }}</td>
                            <td class="text-end">{{ $qty($line->counted_quantity) }}</td>
                            <td class="text-end {{ (float) $line->quantity < 0 ? 'text-danger' : ((float) $line->quantity > 0 ? 'text-success' : '') }}">{{ $qty($line->quantity) }}</td>
                        @else
                            <td class="text-end">{{ $qty($line->quantity) }}</td>
                        @endif
                        <td class="text-end">{{ $qty($result($line, 'unit_cost')) }}</td>
                        <td class="text-end fw-semibold">{{ $qty($result($line, 'amount')) }}</td>
                        <td>{{ $line->notes }}@if($line->expenseAccount)<small class="d-block text-muted">[{{ $line->expenseAccount->code }}] {{ $line->expenseAccount->name }}</small>@endif</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="fw-bold">
                <tr>
                    <td colspan="{{ $isCount ? 7 : 5 }}">{{ __('Total') }}</td>
                    <td class="text-end">{{ $qty($total) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

@if($isDraft && $plan['entry'])
    <div class="card shadow-sm border-0">
        <div class="card-header border-bottom py-3"><h6 class="mb-0 fw-bold">{{ __('Journal Entry Preview') }}</h6></div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th>{{ __('Account') }}</th><th>{{ __('Cost Center') }}</th><th class="text-end">{{ __('Debit') }}</th><th class="text-end">{{ __('Credit') }}</th></tr></thead>
                <tbody>
                    @foreach($plan['entry'] as $row)
                        <tr>
                            <td>{{ $accounts[$row['account_id']] ?? '—' }}</td>
                            <td>{{ $costCenterNames[$row['cost_center_id']] ?? '—' }}</td>
                            <td class="text-end">{{ $row['debit'] ? $qty($row['debit']) : '' }}</td>
                            <td class="text-end">{{ $row['credit'] ? $qty($row['credit']) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@elseif($isDraft && !$plan['errors'])
    <div class="alert alert-secondary">{{ __('Posting it makes no journal entry: only the stock changes.') }}</div>
@endif
@endsection
