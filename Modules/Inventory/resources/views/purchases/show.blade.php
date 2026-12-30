@extends('layouts/contentNavbarLayout')

@section('title', $purchase->invoice_number . ' - ' . __('Purchase Invoices'))

@section('content')
@php
    $locale = app()->getLocale();
    $currency = $purchase->entity?->currency ?? 'KWD';
    $accLabel = fn ($a) => $a ? ('[' . $a->code . '] ' . ($a->translate($locale)?->name ?? $a->translate('ar')?->name ?? $a->code)) : '—';
    $statusMap = [
        'paid' => ['bg-label-success', __('Paid')],
        'partial' => ['bg-label-warning', __('Partially Paid')],
        'unpaid' => ['bg-label-danger', __('Unpaid')],
    ];
    [$stClass, $stLabel] = $statusMap[$purchase->payment_status] ?? ['bg-label-secondary', $purchase->payment_status];
    if ($purchase->isDraft()) {
        [$stClass, $stLabel] = ['bg-label-dark', __('Draft')];
    }
@endphp

<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <span class="badge bg-label-primary font-monospace">{{ $purchase->invoice_number }}</span>
            <span>{{ $purchase->supplier?->name ?? ($purchase->payment_type === 'cash' ? __('Cash Supplier') : '—') }}</span>
            <span class="badge {{ $stClass }} fs-6">{{ $stLabel }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('inventory.dashboard') }}">{{ __('Inventory') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('inventory.purchases.index') }}">{{ __('Purchase Invoices') }}</a></li>
                <li class="breadcrumb-item active">{{ $purchase->invoice_number }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex gap-2">
        <a href="{{ route('inventory.purchases.index', ['entity_id' => $purchase->entity_id]) }}" class="btn btn-outline-secondary btn-sm">
            <i class="icon-base bx bx-arrow-back me-1"></i> {{ __('Back') }}
        </a>

        @if($purchase->isDraft())
            @can('inventory.purchases.create')
                <form method="POST" action="{{ route('inventory.purchases.destroy', $purchase->id) }}" class="m-0" onsubmit="return confirm(@js(__('Delete this draft invoice?')))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger btn-sm"><i class="icon-base bx bx-trash me-1"></i> {{ __('Delete') }}</button>
                </form>
                <a href="{{ route('inventory.purchases.edit', $purchase->id) }}" class="btn btn-outline-primary btn-sm">
                    <i class="icon-base bx bx-edit-alt me-1"></i> {{ __('Edit') }}
                </a>
                <form method="POST" action="{{ route('inventory.purchases.post', $purchase->id) }}" class="m-0" onsubmit="return confirm(@js(__('Post this invoice? It cannot be changed or deleted after that.')))">
                    @csrf
                    <button type="submit" class="btn btn-success btn-sm"><i class="icon-base bx bx-check-double me-1"></i> {{ __('Post Invoice') }}</button>
                </form>
            @endcan
        @elseif($purchase->remaining_amount > 0)
            @can('inventory.purchases.pay')
                <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#registerPaymentModal">
                    <i class="icon-base bx bx-money me-1"></i> {{ __('Register Payment') }}
                </button>
            @endcan
        @endif
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-check-circle me-2 font-20"></i>
        <div>{{ session('success') }}</div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if(isset($errors) && $errors->any())
    <div class="alert alert-danger alert-dismissible d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-error-circle me-2 font-20"></i>
        <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if($purchase->isDraft())
    <div class="alert alert-warning d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-info-circle me-2 font-20"></i>
        <div>{{ __('This invoice is a draft. Its journal entry, stock and assets are made when you post it.') }}</div>
    </div>
@endif

<!-- Invoice Summary Card -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <small class="text-muted d-block">{{ __('Invoice Date') }}</small>
                <div class="fw-semibold">{{ $purchase->invoice_date?->format('Y-m-d') }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">{{ __('Payment Type') }}</small>
                <span class="badge {{ $purchase->payment_type === 'cash' ? 'bg-label-info' : 'bg-label-primary' }}">
                    {{ $purchase->payment_type === 'cash' ? __('Cash') : __('Credit Payment') }}
                </span>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">{{ __('Net Total') }}</small>
                <div class="fw-bold fs-5">{{ number_format((float) $purchase->total_amount, 3) }} {{ $currency }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">{{ __('Remaining Balance') }}</small>
                <div class="fw-bold fs-5 {{ $purchase->remaining_amount > 0 ? 'text-danger' : 'text-success' }}">
                    {{ number_format($purchase->remaining_amount, 3) }} {{ $currency }}
                </div>
            </div>

            @if($purchase->journal_entry_id)
                <div class="col-md-4">
                    <small class="text-muted d-block">{{ __('Purchase Journal Entry') }}</small>
                    <a href="{{ route('accounting.journal-entries.show', $purchase->journal_entry_id) }}" class="btn btn-xs btn-outline-primary mt-1">
                        <i class="icon-base bx bx-link-external me-1"></i>
                        {{ $purchase->journalEntry?->entry_number ?? ('#' . $purchase->journal_entry_id) }}
                    </a>
                </div>
            @endif
            @if($purchase->discount_journal_entry_id)
                <div class="col-md-4">
                    <small class="text-muted d-block">{{ __('Discount Journal Entry') }}</small>
                    <a href="{{ route('accounting.journal-entries.show', $purchase->discount_journal_entry_id) }}" class="btn btn-xs btn-outline-success mt-1">
                        <i class="icon-base bx bx-link-external me-1"></i>
                        {{ $purchase->discountJournalEntry?->entry_number ?? ('#' . $purchase->discount_journal_entry_id) }}
                    </a>
                </div>
            @endif
        </div>
    </div>
</div>

<!-- Items Table -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header border-bottom py-3">
        <h6 class="card-title mb-0 fw-bold">{{ __('Invoice Items') }}</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>{{ __('Inventory Item') }}</th>
                    <th>{{ __('Warehouse') }}</th>
                    <th class="text-center">{{ __('Qty') }}</th>
                    <th class="text-end">{{ __('Unit Price') }}</th>
                    <th class="text-end">{{ __('Line Total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($purchase->items as $line)
                    <tr>
                        <td>
                            @if($line->item)
                                <div class="fw-semibold">{{ $line->item->translate($locale)?->name ?? $line->item->translate('ar')?->name ?? $line->item->code }}</div>
                                <small class="text-muted font-monospace">{{ $line->item->code }}</small>
                            @elseif($line->expenseAccount)
                                <div class="fw-semibold">{{ $accLabel($line->expenseAccount) }}</div>
                            @else
                                <div>{{ $line->description ?? '—' }}</div>
                            @endif
                        </td>
                        <td>{{ $line->warehouse?->translate($locale)?->name ?? $line->warehouse?->translate('ar')?->name ?? '—' }}</td>
                        <td class="text-center">{{ number_format((float) $line->quantity, 3) }}</td>
                        <td class="text-end">{{ number_format((float) $line->unit_price, 3) }}</td>
                        <td class="text-end fw-semibold">{{ number_format((float) $line->line_total, 3) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="table-light">
                <tr>
                    <td colspan="4" class="text-end fw-semibold">{{ __('Subtotal') }}</td>
                    <td class="text-end fw-semibold">{{ number_format((float) $purchase->subtotal, 3) }}</td>
                </tr>
                @if((float) $purchase->discount_amount > 0)
                    <tr>
                        <td colspan="4" class="text-end text-success fw-semibold">{{ __('Earned Discount') }}</td>
                        <td class="text-end text-success fw-semibold">-{{ number_format((float) $purchase->discount_amount, 3) }}</td>
                    </tr>
                @endif
                <tr>
                    <td colspan="4" class="text-end fw-bold">{{ __('Net Total') }}</td>
                    <td class="text-end fw-bold text-primary">{{ number_format((float) $purchase->total_amount, 3) }} {{ $currency }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Assets created by the invoice -->
@php $createdAssets = $purchase->items->flatMap->fixedAssets; @endphp
@if($createdAssets->isNotEmpty())
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header border-bottom py-3">
            <h6 class="card-title mb-0 fw-bold">{{ __('Assets of This Invoice') }} ({{ $createdAssets->count() }})</h6>
        </div>
        <div class="table-responsive" style="max-height: 360px;">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('Asset Code') }}</th>
                        <th>{{ __('Asset Name') }}</th>
                        <th class="text-end">{{ __('Quantity') }}</th>
                        <th class="text-end">{{ __('Purchase Cost') }} ({{ $currency }})</th>
                        <th class="text-center">{{ __('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($createdAssets as $asset)
                        <tr>
                            <td>
                                @can('accounting.fixed-assets.view')
                                    <a href="{{ route('accounting.fixed-assets.show', $asset->id) }}" class="font-monospace">{{ $asset->asset_code }}</a>
                                @else
                                    <span class="font-monospace">{{ $asset->asset_code }}</span>
                                @endcan
                            </td>
                            <td>{{ $asset->name }}</td>
                            <td class="text-end">{{ (float) $asset->quantity }}</td>
                            <td class="text-end">{{ number_format((float) $asset->purchase_cost, 3) }}</td>
                            <td class="text-center"><span class="badge {{ $asset->status->badgeClass() }}">{{ $asset->status->label() }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<!-- Payments History -->
@if($purchase->payments->isNotEmpty())
    <div class="card shadow-sm border-0">
        <div class="card-header border-bottom py-3">
            <h6 class="card-title mb-0 fw-bold">{{ __('Payments History') }}</h6>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('Date') }}</th>
                        <th>{{ __('Cash / Bank Account') }}</th>
                        <th>{{ __('Reference') }}</th>
                        <th class="text-end">{{ __('Amount') }}</th>
                        <th class="text-center">{{ __('Journal Entry') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($purchase->payments as $pay)
                        <tr>
                            <td>{{ $pay->payment_date?->format('Y-m-d') }}</td>
                            <td>{{ $accLabel($pay->paymentAccount) }}</td>
                            <td>{{ $pay->reference ?? '—' }}</td>
                            <td class="text-end fw-bold text-success">{{ number_format((float) $pay->amount, 3) }} {{ $currency }}</td>
                            <td class="text-center">
                                @if($pay->journal_entry_id)
                                    <a href="{{ route('accounting.journal-entries.show', $pay->journal_entry_id) }}" class="btn btn-xs btn-outline-primary">
                                        {{ $pay->journalEntry?->entry_number ?? ('#' . $pay->journal_entry_id) }}
                                    </a>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<!-- Register Payment Modal -->
@if(!$purchase->isDraft() && $purchase->remaining_amount > 0)
    @can('inventory.purchases.pay')
        <div class="modal fade" id="registerPaymentModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" action="{{ route('inventory.purchases.pay', $purchase->id) }}">
                        @csrf
                        <div class="modal-header border-bottom">
                            <h5 class="modal-title fw-bold">{{ __('Register Supplier Payment') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-light border py-2 mb-3 small">
                                {{ __('Remaining Balance') }}: <strong>{{ number_format($purchase->remaining_amount, 3) }} {{ $currency }}</strong>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">{{ __('Payment Date') }} <span class="text-danger">*</span></label>
                                <input type="date" name="payment_date" class="form-control" value="{{ now()->toDateString() }}" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">{{ __('Amount') }} <span class="text-danger">*</span></label>
                                <input type="number" step="0.001" min="0.001" max="{{ $purchase->remaining_amount }}" name="amount" class="form-control" value="{{ $purchase->remaining_amount }}" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">{{ __('Cash / Bank Account') }}</label>
                                <select name="payment_account_id" class="form-select select2" data-control="select2" data-dropdown-parent="#registerPaymentModal" data-allow-clear="true" data-placeholder="{{ __('Use Default from Routing Settings') }}">
                                    <option value="">{{ __('Use Default from Routing Settings') }}</option>
                                    @foreach($cashAccounts as $acc)
                                        <option value="{{ $acc->id }}">{{ $accLabel($acc) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-0">
                                <label class="form-label fw-semibold">{{ __('Reference') }}</label>
                                <input type="text" name="reference" class="form-control">
                            </div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn btn-success">{{ __('Confirm Payment') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan
@endif
@endsection
