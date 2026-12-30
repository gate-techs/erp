@extends('layouts/contentNavbarLayout')

@section('title', __('Edit Fixed Asset') . ' - ' . $fixedAsset->asset_code)

@section('content')
@php
    $locale = app()->getLocale();
    $accLabel = fn ($a) => '[' . $a->code . '] ' . ($a->translate($locale)?->name ?? $a->translate('ar')?->name ?? $a->code);
    $financialLocked = $hasPostedDep || $fixedAsset->status->value === 'disposed';
@endphp

<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-edit-alt text-primary fs-3"></i>
            {{ __('Edit Fixed Asset') }}:
            <span class="badge bg-label-primary font-monospace">{{ $fixedAsset->asset_code }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('accounting.dashboard') }}">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.fixed-assets.index', ['entity_id' => $fixedAsset->entity_id]) }}">{{ __('Fixed Assets') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.fixed-assets.show', $fixedAsset->id) }}">{{ $fixedAsset->asset_code }}</a></li>
                <li class="breadcrumb-item active">{{ __('Edit') }}</li>
            </ol>
        </nav>
    </div>

    <a href="{{ route('accounting.fixed-assets.show', $fixedAsset->id) }}" class="btn btn-outline-secondary btn-sm">
        <i class="icon-base bx bx-arrow-back me-1"></i> {{ __('Back') }}
    </a>
</div>

@if($errors->any())
    <div class="alert alert-danger mb-4">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if($financialLocked)
    <div class="alert alert-warning d-flex align-items-center mb-4">
        <i class="icon-base bx bx-lock-alt me-2 font-20"></i>
        <div>{{ __('Financial fields and accounts are locked because this asset already has posted depreciation entries or has been disposed. You can still update the name, code, serial number, cost center, execution mode, and notes.') }}</div>
    </div>
@endif

<form method="POST" action="{{ route('accounting.fixed-assets.update', $fixedAsset->id) }}">
    @csrf
    @method('PUT')

    <div class="card mb-4">
        <div class="card-header border-bottom">
            <h6 class="fw-bold mb-0">{{ __('Asset Information') }}</h6>
        </div>
        <div class="card-body pt-4">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold">{{ __('Asset Code') }} <span class="text-danger">*</span></label>
                    <input type="text" name="asset_code" class="form-control" value="{{ old('asset_code', $fixedAsset->asset_code) }}" required>
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-semibold">{{ __('Asset Name') }} <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" value="{{ old('name', $fixedAsset->name) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Serial Number') }}</label>
                    <input type="text" name="serial_number" class="form-control" value="{{ old('serial_number', $fixedAsset->serial_number) }}">
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Cost Center') }}</label>
                    <select name="cost_center_id" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('None') }}">
                        <option value="">{{ __('None') }}</option>
                        @foreach($costCenters as $cc)
                            <option value="{{ $cc->id }}" @selected(old('cost_center_id', $fixedAsset->cost_center_id) == $cc->id)>
                                {{ $cc->code }} — {{ $cc->translate($locale)?->name ?? $cc->translate('ar')?->name ?? $cc->code }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Journal') }}</label>
                    <select name="journal_id" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('Default Journal') }}">
                        <option value="">{{ __('Default Journal') }}</option>
                        @foreach($journals as $j)
                            <option value="{{ $j->id }}" @selected(old('journal_id', $fixedAsset->journal_id) == $j->id)>
                                {{ $j->code }} — {{ $j->translate($locale)?->name ?? $j->translate('ar')?->name ?? $j->code }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Execution Mode') }} <span class="text-danger">*</span></label>
                    <select name="execution_mode" class="form-select" required>
                        <option value="draft" @selected(old('execution_mode', $fixedAsset->execution_mode->value) === 'draft')>{{ __('Draft Entry (Manual Review)') }}</option>
                        <option value="auto_post" @selected(old('execution_mode', $fixedAsset->execution_mode->value) === 'auto_post')>{{ __('Auto-Post Monthly') }}</option>
                    </select>
                </div>

                <div class="col-12">
                    <label class="form-label fw-semibold">{{ __('Notes / Journal Narration') }}</label>
                    <textarea name="notes" rows="3" class="form-control" placeholder="{{ __('Written here will appear in the asset journal entry narration...') }}">{{ old('notes', $fixedAsset->notes) }}</textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header border-bottom">
            <h6 class="fw-bold mb-0">{{ __('Financial & Depreciation Settings') }}</h6>
        </div>
        <div class="card-body pt-4">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Purchase Date') }}</label>
                    <input type="date" name="purchase_date" class="form-control" value="{{ old('purchase_date', $fixedAsset->purchase_date?->format('Y-m-d')) }}" {{ $financialLocked ? 'disabled' : 'required' }}>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Depreciation Start Date') }}</label>
                    <input type="date" name="depreciation_start_date" class="form-control" value="{{ old('depreciation_start_date', $fixedAsset->depreciation_start_date?->format('Y-m-d')) }}" {{ $financialLocked ? 'disabled' : 'required' }}>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Useful Life (Months)') }}</label>
                    <input type="number" name="useful_life_months" min="1" max="600" class="form-control" value="{{ old('useful_life_months', $fixedAsset->useful_life_months) }}" {{ $financialLocked ? 'disabled' : 'required' }}>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Purchase Cost') }}</label>
                    <input type="number" step="0.001" min="0" name="purchase_cost" class="form-control" value="{{ old('purchase_cost', (float) $fixedAsset->purchase_cost) }}" {{ $financialLocked ? 'disabled' : 'required' }} @readonly($fixedAsset->purchase_invoice_item_id)>
                    @if($fixedAsset->purchase_invoice_item_id)
                        <small class="text-muted">{{ __('The cost comes from the purchase invoice.') }}</small>
                    @endif
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Salvage Value') }}</label>
                    <input type="number" step="0.001" min="0" name="salvage_value" class="form-control" value="{{ old('salvage_value', (float) $fixedAsset->salvage_value) }}" {{ $financialLocked ? 'disabled' : '' }}>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Opening Accumulated Depreciation') }}</label>
                    <input type="number" step="0.001" min="0" name="opening_accumulated_depreciation" class="form-control" value="{{ old('opening_accumulated_depreciation', (float) $fixedAsset->opening_accumulated_depreciation) }}" {{ $financialLocked ? 'disabled' : '' }}>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Asset Account') }}</label>
                    <select name="asset_account_id" class="form-select select2" data-control="select2" {{ $financialLocked ? 'disabled' : 'required' }}>
                        @foreach($assetAccounts as $acc)
                            <option value="{{ $acc->id }}" @selected(old('asset_account_id', $fixedAsset->asset_account_id) == $acc->id)>{{ $accLabel($acc) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Accumulated Depreciation Account') }}</label>
                    <select name="accumulated_depreciation_account_id" class="form-select select2" data-control="select2" {{ $financialLocked ? 'disabled' : 'required' }}>
                        @foreach($assetAccounts as $acc)
                            <option value="{{ $acc->id }}" @selected(old('accumulated_depreciation_account_id', $fixedAsset->accumulated_depreciation_account_id) == $acc->id)>{{ $accLabel($acc) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Depreciation Expense Account') }}</label>
                    <select name="depreciation_expense_account_id" class="form-select select2" data-control="select2" {{ $financialLocked ? 'disabled' : 'required' }}>
                        @foreach($expenseAccounts as $acc)
                            <option value="{{ $acc->id }}" @selected(old('depreciation_expense_account_id', $fixedAsset->depreciation_expense_account_id) == $acc->id)>{{ $accLabel($acc) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="{{ route('accounting.fixed-assets.show', $fixedAsset->id) }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
        <button type="submit" class="btn btn-primary">
            <i class="icon-base bx bx-save me-1"></i> {{ __('Save Changes') }}
        </button>
    </div>
</form>
@endsection
