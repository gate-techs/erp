@extends('layouts/contentNavbarLayout')

@section('title', $fixedAsset->name . ' - ' . __('Fixed Assets'))

@section('content')
@php
    $locale = app()->getLocale();
    $currency = $fixedAsset->entity?->currency ?? 'KWD';
    $accName = fn ($acc) => $acc ? ($acc->code . ' — ' . ($acc->translate($locale)?->name ?? $acc->translate('ar')?->name ?? $acc->code)) : '—';
@endphp

<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <span class="badge bg-label-primary font-monospace">{{ $fixedAsset->asset_code }}</span>
            <span>{{ $fixedAsset->name }}</span>
            <span class="badge {{ $fixedAsset->status->badgeClass() }} fs-6">{{ $fixedAsset->status->label() }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('accounting.dashboard') }}">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.fixed-assets.index', ['entity_id' => $fixedAsset->entity_id]) }}">{{ __('Fixed Assets') }}</a></li>
                <li class="breadcrumb-item active">{{ $fixedAsset->asset_code }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('accounting.fixed-assets.index', ['entity_id' => $fixedAsset->entity_id]) }}" class="btn btn-outline-secondary btn-sm">
            <i class="icon-base bx bx-arrow-back me-1"></i>
            {{ __('Back') }}
        </a>

        @can('accounting.fixed-assets.edit')
            <a href="{{ route('accounting.fixed-assets.edit', $fixedAsset->id) }}" class="btn btn-outline-primary btn-sm">
                <i class="icon-base bx bx-edit-alt me-1"></i>
                {{ __('Edit') }}
            </a>
        @endcan

        @if($fixedAsset->isDraft())
            @can('accounting.fixed-assets.delete')
                <form method="POST" action="{{ route('accounting.fixed-assets.destroy', $fixedAsset->id) }}" class="m-0" onsubmit="return confirm(@js(__('Delete this draft asset?')))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger btn-sm"><i class="icon-base bx bx-trash me-1"></i> {{ __('Delete') }}</button>
                </form>
            @endcan
            @can('accounting.fixed-assets.edit')
                <form method="POST" action="{{ route('accounting.fixed-assets.activate', $fixedAsset->id) }}" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-success btn-sm"><i class="icon-base bx bx-check-double me-1"></i> {{ __('Activate Asset') }}</button>
                </form>
            @endcan
        @endif

        @if(in_array($fixedAsset->status->value, ['active', 'paused'], true))
            @can('accounting.fixed-assets.edit')
                <form method="POST" action="{{ route('accounting.fixed-assets.toggle-pause', $fixedAsset->id) }}" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-outline-warning btn-sm">
                        <i class="icon-base bx {{ $fixedAsset->status->value === 'active' ? 'bx-pause' : 'bx-play' }} me-1"></i>
                        {{ $fixedAsset->status->value === 'active' ? __('Pause Depreciation') : __('Resume Depreciation') }}
                    </button>
                </form>
            @endcan
        @endif

        @if(!in_array($fixedAsset->status->value, ['disposed', 'draft'], true))
            @can('accounting.fixed-assets.dispose')
                <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#disposeAssetModal">
                    <i class="icon-base bx bx-x-circle me-1"></i>
                    {{ __('Dispose / Sell Asset') }}
                </button>
            @endcan
        @endif
    </div>
</div>

<!-- Alerts -->
@if(session('success'))
    <div class="alert alert-success alert-dismissible d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-check-circle me-2 font-20"></i>
        <div>{{ session('success') }}</div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(isset($errors) && $errors->any())
    <div class="alert alert-danger alert-dismissible d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-error-circle me-2 font-20"></i>
        <div>
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if($fixedAsset->isDraft())
    <div class="alert alert-warning d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-info-circle me-2 font-20"></i>
        <div>{{ __('This asset is a draft. Review its useful life and accounts, then activate it to start its depreciation.') }}</div>
    </div>
@endif

<!-- Summary KPIs -->
<div class="row g-4 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <span class="text-muted small d-block mb-1">{{ __('Purchase Cost') }}</span>
                <h4 class="mb-0 fw-bold">{{ number_format((float) $fixedAsset->purchase_cost, 3) }} <small class="fs-6 text-muted">{{ $currency }}</small></h4>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <span class="text-muted small d-block mb-1">{{ __('Accumulated Depreciation') }}</span>
                <h4 class="mb-0 fw-bold text-warning">{{ number_format((float) $fixedAsset->accumulated_depreciation, 3) }} <small class="fs-6 text-muted">{{ $currency }}</small></h4>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <span class="text-muted small d-block mb-1">{{ __('Net Book Value') }}</span>
                <h4 class="mb-0 fw-bold text-success">{{ number_format($fixedAsset->net_book_value, 3) }} <small class="fs-6 text-muted">{{ $currency }}</small></h4>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <span class="text-muted small d-block mb-1">{{ __('Monthly Depreciation') }}</span>
                <h4 class="mb-0 fw-bold text-info">{{ number_format($fixedAsset->monthly_depreciation, 3) }} <small class="fs-6 text-muted">{{ $currency }}</small></h4>
            </div>
        </div>
    </div>
</div>

<!-- Asset Details Card -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header border-bottom py-3">
        <h6 class="card-title mb-0 fw-bold">{{ __('Asset Information') }}</h6>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <small class="text-muted d-block">{{ __('Asset Cost Account') }}</small>
                <div class="fw-semibold">{{ $accName($fixedAsset->assetAccount) }}</div>
            </div>
            <div class="col-md-4">
                <small class="text-muted d-block">{{ __('Accumulated Depreciation Account') }}</small>
                <div class="fw-semibold">{{ $accName($fixedAsset->accumulatedDepreciationAccount) }}</div>
            </div>
            <div class="col-md-4">
                <small class="text-muted d-block">{{ __('Depreciation Expense Account') }}</small>
                <div class="fw-semibold">{{ $accName($fixedAsset->depreciationExpenseAccount) }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">{{ __('Asset Category') }}</small>
                <div class="fw-semibold">{{ $fixedAsset->category?->name ?? '—' }}</div>
            </div>
            @if((float) $fixedAsset->quantity !== 1.0)
                <div class="col-md-3">
                    <small class="text-muted d-block">{{ __('Quantity') }}</small>
                    <div class="fw-semibold">{{ (float) $fixedAsset->quantity }}</div>
                </div>
            @endif
            @if($purchaseInvoice = $fixedAsset->purchaseInvoiceItem?->purchaseInvoice)
                <div class="col-md-3">
                    <small class="text-muted d-block">{{ __('Purchase Invoice') }}</small>
                    @can('inventory.purchases.view')
                        <a href="{{ route('inventory.purchases.show', $purchaseInvoice->id) }}" class="fw-semibold">{{ $purchaseInvoice->invoice_number }}</a>
                    @else
                        <div class="fw-semibold">{{ $purchaseInvoice->invoice_number }}</div>
                    @endcan
                </div>
            @endif
            <div class="col-md-3">
                <small class="text-muted d-block">{{ __('Purchase Date') }}</small>
                <div class="fw-semibold">{{ $fixedAsset->purchase_date?->format('Y-m-d') }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">{{ __('Depreciation Start Date') }}</small>
                <div class="fw-semibold">{{ $fixedAsset->depreciation_start_date?->format('Y-m-d') }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">{{ __('Useful Life (Months)') }}</small>
                <div class="fw-semibold">{{ $fixedAsset->useful_life_months }} {{ __('Months') }}</div>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block">{{ __('Execution Mode') }}</small>
                <span class="badge {{ $fixedAsset->execution_mode->badgeClass() }}">{{ $fixedAsset->execution_mode->label() }}</span>
            </div>
            @if($fixedAsset->acquisition_journal_entry_id)
                <div class="col-md-4">
                    <small class="text-muted d-block">{{ __('Purchase Journal Entry') }}</small>
                    <a href="{{ route('accounting.journal-entries.show', $fixedAsset->acquisition_journal_entry_id) }}" class="btn btn-xs btn-outline-primary mt-1">
                        <i class="icon-base bx bx-link-external me-1"></i>
                        {{ $fixedAsset->acquisitionJournalEntry?->entry_number ?? ('#' . $fixedAsset->acquisition_journal_entry_id) }}
                    </a>
                </div>
            @endif
            @if($fixedAsset->disposal_journal_entry_id)
                <div class="col-md-4">
                    <small class="text-muted d-block">{{ __('Disposal Journal Entry') }} ({{ $fixedAsset->disposal_date?->format('Y-m-d') }})</small>
                    <a href="{{ route('accounting.journal-entries.show', $fixedAsset->disposal_journal_entry_id) }}" class="btn btn-xs btn-outline-danger mt-1">
                        <i class="icon-base bx bx-link-external me-1"></i>
                        {{ $fixedAsset->disposalJournalEntry?->entry_number ?? ('#' . $fixedAsset->disposal_journal_entry_id) }}
                    </a>
                </div>
            @endif
        </div>
    </div>
</div>

<!-- Monthly Depreciation Schedule Table -->
<div class="card shadow-sm border-0">
    <div class="card-header border-bottom py-3">
        <h6 class="card-title mb-0 fw-bold">{{ __('Monthly Depreciation Schedule') }}</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="text-center">#</th>
                    <th class="text-center">{{ __('Depreciation Date') }}</th>
                    <th class="text-center">{{ __('Period') }}</th>
                    <th class="text-end">{{ __('Depreciation Amount') }}</th>
                    <th class="text-end">{{ __('Accumulated After') }}</th>
                    <th class="text-end">{{ __('Net Book Value After') }}</th>
                    <th class="text-center">{{ __('Status') }}</th>
                    <th class="text-center">{{ __('Journal Entry') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($fixedAsset->depreciations as $line)
                    @php
                        $badge = match($line->status) {
                            'posted' => 'bg-label-success',
                            'draft' => 'bg-label-warning',
                            'cancelled' => 'bg-label-secondary',
                            default => 'bg-label-info',
                        };
                    @endphp
                    <tr>
                        <td class="text-center">{{ $line->period_number }}</td>
                        <td class="text-center">{{ $line->depreciation_date?->format('Y-m-d') }}</td>
                        <td class="text-center"><span class="badge bg-label-secondary font-monospace">{{ $line->period_key }}</span></td>
                        <td class="text-end fw-semibold">{{ number_format((float) $line->amount, 3) }}</td>
                        <td class="text-end text-warning">{{ number_format((float) $line->accumulated_after, 3) }}</td>
                        <td class="text-end text-success">{{ number_format((float) $line->net_book_value_after, 3) }}</td>
                        <td class="text-center"><span class="badge {{ $badge }}">{{ __(ucfirst($line->status)) }}</span></td>
                        <td class="text-center">
                            @if($line->journal_entry_id)
                                <a href="{{ route('accounting.journal-entries.show', $line->journal_entry_id) }}" class="btn btn-xs btn-outline-primary">
                                    <i class="icon-base bx bx-link-external me-1"></i>
                                    {{ $line->journalEntry?->entry_number ?? ('#' . $line->journal_entry_id) }}
                                </a>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center py-4 text-muted">{{ __('No depreciation schedule lines.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Dispose / Sell Asset Modal -->
@if(!in_array($fixedAsset->status->value, ['disposed', 'draft'], true))
    @can('accounting.fixed-assets.dispose')
        <div class="modal fade" id="disposeAssetModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" action="{{ route('accounting.fixed-assets.dispose', $fixedAsset->id) }}">
                        @csrf
                        <div class="modal-header border-bottom">
                            <h5 class="modal-title fw-bold">{{ __('Dispose / Sell Asset') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-light border py-2 mb-3 small">
                                {{ __('Current Net Book Value') }}: <strong>{{ number_format($fixedAsset->net_book_value, 3) }} {{ $currency }}</strong>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">{{ __('Disposal Date') }} <span class="text-danger">*</span></label>
                                <input type="date" name="disposal_date" class="form-control" value="{{ now()->toDateString() }}" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">{{ __('Sale Amount (0 for Scrap)') }}</label>
                                <input type="number" step="0.001" min="0" name="disposal_amount" class="form-control" value="0">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">{{ __('Proceeds Account (Bank / Cash)') }}</label>
                                <select name="proceeds_account_id" class="form-select select2" data-control="select2" data-dropdown-parent="#disposeAssetModal" data-allow-clear="true" data-placeholder="{{ __('Select if sold for cash/bank') }}">
                                    <option value="">{{ __('Select if sold for cash/bank') }}</option>
                                    @foreach($proceedsAccounts as $acc)
                                        <option value="{{ $acc->id }}">{{ $accName($acc) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">{{ __('Gain / Loss Account') }}</label>
                                <select name="gain_loss_account_id" class="form-select select2" data-control="select2" data-dropdown-parent="#disposeAssetModal" data-allow-clear="true" data-placeholder="{{ __('Select Gain/Loss Account') }}">
                                    <option value="">{{ __('Select Gain/Loss Account') }}</option>
                                    @foreach($gainLossAccounts as $acc)
                                        <option value="{{ $acc->id }}">{{ $accName($acc) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-0">
                                <label class="form-label fw-semibold">{{ __('Notes') }}</label>
                                <textarea name="disposal_notes" rows="2" class="form-control"></textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn btn-danger">{{ __('Confirm Disposal') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan
@endif
@endsection
