@extends('layouts/contentNavbarLayout')

@section('title', __('Add Fixed Asset') . ' - ' . config('variables.templateName'))

@section('content')
@php
    $locale = app()->getLocale();
    $accountLabel = function ($acc) use ($locale) {
        if (!$acc) return '-';
        $name = $acc->translate($locale)?->name ?? $acc->translate('ar')?->name ?? $acc->code;
        return $acc->code . ' — ' . $name;
    };
    $currency = $selectedEntity?->currency ?? 'KWD';
@endphp

<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-plus-circle text-primary font-24"></i>
            <span>{{ __('Add Fixed Asset') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.dashboard') }}">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.fixed-assets.index', ['entity_id' => $selectedEntity?->id]) }}">{{ __('Fixed Assets') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Add Fixed Asset') }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex align-items-center gap-2">
        @if($entities->count() > 1)
            <form method="GET" action="{{ route('accounting.fixed-assets.create') }}" id="entitySwitchForm" class="m-0" style="min-width: 240px;">
                <select name="entity_id" id="header_entity_id" class="form-select select2" data-control="select2">
                    @foreach($entities as $entity)
                        <option value="{{ $entity->id }}" @selected($selectedEntity?->id === $entity->id)>
                            {{ $entity->translate($locale)?->name ?? $entity->translate('ar')?->name ?? $entity->code }} ({{ $entity->code }})
                        </option>
                    @endforeach
                </select>
            </form>
        @endif

        <a href="{{ route('accounting.fixed-assets.index', ['entity_id' => $selectedEntity?->id]) }}" class="btn btn-outline-secondary">
            <i class="icon-base bx bx-arrow-back me-1"></i>
            {{ __('Back') }}
        </a>
    </div>
</div>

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

@if(!$selectedEntity)
    <div class="alert alert-info">{{ __('Please create an accounting entity first.') }}</div>
@else
    <form method="POST" action="{{ route('accounting.fixed-assets.store') }}">
        @csrf
        <input type="hidden" name="entity_id" value="{{ $selectedEntity->id }}">

        <!-- 1. Basic Asset Information -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header border-bottom py-3">
                <h6 class="card-title mb-0 fw-bold d-flex align-items-center gap-2">
                    <i class="icon-base bx bx-info-circle text-primary"></i>
                    <span>{{ __('Asset Information') }}</span>
                </h6>
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">{{ __('Asset Code') }} <span class="text-danger">*</span></label>
                        <input type="text" name="asset_code" class="form-control" value="{{ old('asset_code', $suggestedCode) }}" required>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">{{ __('Asset Name') }} <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" value="{{ old('name') }}" required placeholder="{{ __('e.g. HP Laptop - Administration') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ __('Serial Number (Optional)') }}</label>
                        <input type="text" name="serial_number" class="form-control" value="{{ old('serial_number') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ __('Cost Center (Optional)') }}</label>
                        <select name="cost_center_id" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('None') }}">
                            <option value="">{{ __('None') }}</option>
                            @foreach($costCenters as $cc)
                                <option value="{{ $cc->id }}" @selected(old('cost_center_id') == $cc->id)>
                                    {{ $cc->code }} — {{ $cc->translate($locale)?->name ?? $cc->translate('ar')?->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ __('Journal') }}</label>
                        <select name="journal_id" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('Default General Journal') }}">
                            <option value="">{{ __('Default General Journal') }}</option>
                            @foreach($journals as $journal)
                                <option value="{{ $journal->id }}" @selected(old('journal_id') == $journal->id)>
                                    {{ $journal->code }} — {{ $journal->translate($locale)?->name ?? $journal->translate('ar')?->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Accounting Accounts Mapping -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header border-bottom py-3">
                <h6 class="card-title mb-0 fw-bold d-flex align-items-center gap-2">
                    <i class="icon-base bx bx-git-repo-forked text-primary"></i>
                    <span>{{ __('Accounting Accounts') }}</span>
                </h6>
                <small class="text-muted">{{ __('Selecting a 1201/1202 cost account automatically suggests its accumulated & expense accounts.') }}</small>
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ __('Asset Cost Account') }} <span class="text-danger">*</span></label>
                        <select name="asset_account_id" id="fa_asset_account_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('Select Asset Account (1201 / 1202)') }}" required>
                            <option value="">{{ __('Select Asset Account (1201 / 1202)') }}</option>
                            @foreach($assetAccounts as $acc)
                                <option value="{{ $acc->id }}" data-code="{{ $acc->code }}" @selected(old('asset_account_id') == $acc->id)>
                                    {{ $accountLabel($acc) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ __('Accumulated Depreciation Account') }} <span class="text-danger">*</span></label>
                        <select name="accumulated_depreciation_account_id" id="fa_accum_account_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('Select Accumulated Account') }}" required>
                            <option value="">{{ __('Select Accumulated Account') }}</option>
                            @foreach($assetAccounts as $acc)
                                <option value="{{ $acc->id }}" @selected(old('accumulated_depreciation_account_id') == $acc->id)>
                                    {{ $accountLabel($acc) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ __('Depreciation Expense Account') }} <span class="text-danger">*</span></label>
                        <select name="depreciation_expense_account_id" id="fa_expense_account_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('Select Expense Account') }}" required>
                            <option value="">{{ __('Select Expense Account') }}</option>
                            @foreach($expenseAccounts as $acc)
                                <option value="{{ $acc->id }}" @selected(old('depreciation_expense_account_id') == $acc->id)>
                                    {{ $accountLabel($acc) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Cost, Acquisition & Automatic Depreciation Schedule -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header border-bottom py-3">
                <h6 class="card-title mb-0 fw-bold d-flex align-items-center gap-2">
                    <i class="icon-base bx bx-calculator text-primary"></i>
                    <span>{{ __('Cost & Automatic Depreciation') }}</span>
                </h6>
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ __('Entry Type') }} <span class="text-danger">*</span></label>
                        <select name="acquisition_type" id="fa_acquisition_type" class="form-select select2" data-control="select2" data-hide-search="true" required>
                            <option value="purchase" @selected(old('acquisition_type', 'purchase') === 'purchase')>{{ __('New Purchase (Generate Purchase Entry)') }}</option>
                            <option value="opening" @selected(old('acquisition_type') === 'opening')>{{ __('Existing / Opening Asset (No Purchase Entry)') }}</option>
                        </select>
                    </div>

                    <div class="col-md-6" id="fa_payment_wrapper">
                        <label class="form-label fw-semibold">{{ __('Payment / Supplier Account') }} <span class="text-danger">*</span></label>
                        <select name="payment_account_id" id="fa_payment_account_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('Select Bank / Cash / Supplier Account') }}" required>
                            <option value="">{{ __('Select Bank / Cash / Supplier Account') }}</option>
                            @foreach($paymentAccounts as $acc)
                                <option value="{{ $acc->id }}" @selected(old('payment_account_id') == $acc->id)>
                                    {{ $accountLabel($acc) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-6 d-none" id="fa_opening_accum_wrapper">
                        <label class="form-label fw-semibold">{{ __('Previous Accumulated Depreciation') }}</label>
                        <input type="number" step="0.001" min="0" name="opening_accumulated_depreciation" id="fa_opening_accum" class="form-control" value="{{ old('opening_accumulated_depreciation', 0) }}">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ __('Purchase Cost') }} <span class="text-danger">*</span></label>
                        <input type="number" step="0.001" min="0.001" name="purchase_cost" id="fa_purchase_cost" class="form-control" value="{{ old('purchase_cost') }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ __('Salvage Value') }}</label>
                        <input type="number" step="0.001" min="0" name="salvage_value" id="fa_salvage_value" class="form-control" value="{{ old('salvage_value', 0) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ __('Useful Life (Months)') }} <span class="text-danger">*</span></label>
                        <input type="number" min="1" max="600" name="useful_life_months" id="fa_useful_life_months" class="form-control" value="{{ old('useful_life_months', 60) }}" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ __('Purchase Date') }} <span class="text-danger">*</span></label>
                        <input type="date" name="purchase_date" id="fa_purchase_date" class="form-control" value="{{ old('purchase_date', now()->toDateString()) }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ __('Depreciation Start Date') }} <span class="text-danger">*</span></label>
                        <input type="date" name="depreciation_start_date" id="fa_dep_start_date" class="form-control" value="{{ old('depreciation_start_date', now()->toDateString()) }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ __('Execution Mode') }} <span class="text-danger">*</span></label>
                        <select name="execution_mode" class="form-select select2" data-control="select2" data-hide-search="true" required>
                            @foreach(\Modules\Accounting\Enums\RecognitionExecutionMode::cases() as $mode)
                                <option value="{{ $mode->value }}" @selected(old('execution_mode', 'draft') === $mode->value)>{{ $mode->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">{{ __('Notes') }}</label>
                        <textarea name="notes" rows="2" class="form-control">{{ old('notes') }}</textarea>
                    </div>

                    <div class="col-12">
                        <div class="alert alert-light border d-flex align-items-center justify-content-between mb-0 py-3">
                            <span class="fw-semibold text-muted">{{ __('Estimated Monthly Depreciation') }}:</span>
                            <strong class="fs-5 text-primary" id="fa_monthly_preview">0.000 {{ $currency }}</strong>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-footer bg-transparent border-top py-3 d-flex justify-content-end gap-2">
                <a href="{{ route('accounting.fixed-assets.index', ['entity_id' => $selectedEntity->id]) }}" class="btn btn-outline-secondary">
                    {{ __('Cancel') }}
                </a>
                <button type="submit" class="btn btn-primary px-4">
                    <i class="icon-base bx bx-save me-1"></i>
                    {{ __('Save Asset & Generate Schedule') }}
                </button>
            </div>
        </div>
    </form>
@endif
@endsection

@section('page-script')
@php
    $codeMapJson = $accountCodeMap;
@endphp
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;

    if ($) {
        $('#header_entity_id').on('change', function () {
            $('#entitySwitchForm').trigger('submit');
        });
    }

    const codeMap = @json($codeMapJson);

    if ($) {
        $('#fa_asset_account_id').on('change', function () {
            const code = $(this).find(':selected').data('code') || '';
            if (/^120[12]\d{2}01$/.test(String(code))) {
                const accumCode = String(code).slice(0, 6) + '02';
                const expPrefix = String(code).startsWith('1201') ? '5301' : '5302';
                const expCode = expPrefix + String(code).slice(4, 6);
                if (codeMap[accumCode]) {
                    $('#fa_accum_account_id').val(codeMap[accumCode]).trigger('change');
                }
                if (codeMap[expCode]) {
                    $('#fa_expense_account_id').val(codeMap[expCode]).trigger('change');
                }
            }
        });
    }

    const payWrap = document.getElementById('fa_payment_wrapper');
    const paySelect = document.getElementById('fa_payment_account_id');
    const openWrap = document.getElementById('fa_opening_accum_wrapper');

    function syncAcqType() {
        const val = $ ? $('#fa_acquisition_type').val() : document.getElementById('fa_acquisition_type')?.value;
        if (val === 'opening') {
            payWrap.classList.add('d-none');
            paySelect.removeAttribute('required');
            openWrap.classList.remove('d-none');
        } else {
            payWrap.classList.remove('d-none');
            paySelect.setAttribute('required', 'required');
            openWrap.classList.add('d-none');
        }
        updateMonthlyPreview();
    }

    const costEl = document.getElementById('fa_purchase_cost');
    const salvEl = document.getElementById('fa_salvage_value');
    const openEl = document.getElementById('fa_opening_accum');
    const lifeEl = document.getElementById('fa_useful_life_months');
    const previewEl = document.getElementById('fa_monthly_preview');

    function updateMonthlyPreview() {
        if (!previewEl) return;
        const val = $ ? $('#fa_acquisition_type').val() : document.getElementById('fa_acquisition_type')?.value;
        const cost = parseFloat(costEl?.value || 0) || 0;
        const salv = parseFloat(salvEl?.value || 0) || 0;
        const open = (val === 'opening') ? (parseFloat(openEl?.value || 0) || 0) : 0;
        const life = Math.max(1, parseInt(lifeEl?.value || 1, 10) || 1);
        const monthly = Math.max(0, (cost - salv - open) / life);
        previewEl.textContent = monthly.toFixed(3) + ' {{ $currency }}';
    }

    if ($) {
        $('#fa_acquisition_type').on('change', syncAcqType);
    }
    syncAcqType();

    [costEl, salvEl, openEl, lifeEl].forEach(el => {
        if (el) el.addEventListener('input', updateMonthlyPreview);
    });
});
</script>
@endsection
