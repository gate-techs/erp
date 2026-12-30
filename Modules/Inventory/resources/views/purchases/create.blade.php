@extends('layouts/contentNavbarLayout')

@section('title', ($invoice ? __('Edit Purchase Invoice') : __('New Purchase Invoice')) . ' - ' . config('variables.templateName'))

@section('content')
@php
    $locale = app()->getLocale();
    $currency = $selectedEntity?->currency ?? 'KWD';
    $title = $invoice ? __('Edit Purchase Invoice') . ' ' . $invoice->invoice_number : __('New Purchase Invoice');
    $value = fn (string $field, $default = null) => old($field, $invoice ? $invoice->{$field} : $default);
    $accLabel = fn ($a) => '[' . $a->code . '] ' . ($a->translate($locale)?->name ?? $a->translate('ar')?->name ?? $a->code);
@endphp

<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-cart-add text-primary font-24"></i>
            <span>{{ $title }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('inventory.dashboard') }}">{{ __('Inventory') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('inventory.purchases.index') }}">{{ __('Purchase Invoices') }}</a></li>
                <li class="breadcrumb-item active">{{ $title }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex align-items-center gap-2">
        @if(!$invoice && $entities->count() > 1)
            <form method="GET" action="{{ route('inventory.purchases.create') }}" id="entitySwitchForm" class="m-0" style="min-width: 240px;">
                <select name="entity_id" id="header_entity_id" class="form-select select2" data-control="select2">
                    @foreach($entities as $entity)
                        <option value="{{ $entity->id }}" @selected($selectedEntity?->id === $entity->id)>
                            {{ $entity->translate($locale)?->name ?? $entity->translate('ar')?->name ?? $entity->code }} ({{ $entity->code }})
                        </option>
                    @endforeach
                </select>
            </form>
        @endif

        <a href="{{ $invoice ? route('inventory.purchases.show', $invoice->id) : route('inventory.purchases.index', ['entity_id' => $selectedEntity?->id]) }}" class="btn btn-outline-secondary">
            <i class="icon-base bx bx-arrow-back me-1"></i> {{ __('Back') }}
        </a>
    </div>
</div>

@if(isset($errors) && $errors->any())
    <div class="alert alert-danger alert-dismissible d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-error-circle me-2 font-20"></i>
        <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if(!$selectedEntity)
    <div class="alert alert-info">{{ __('Please create an accounting entity first.') }}</div>
@else
    <form method="POST" action="{{ $invoice ? route('inventory.purchases.update', $invoice->id) : route('inventory.purchases.store') }}" id="purchaseInvoiceForm">
        @csrf
        @if($invoice)
            @method('PUT')
        @endif
        <input type="hidden" name="entity_id" value="{{ $selectedEntity->id }}">

        <!-- 1. Invoice Header -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header border-bottom py-3">
                <h6 class="card-title mb-0 fw-bold">{{ __('Invoice Information') }}</h6>
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">{{ __('Invoice #') }} <span class="text-danger">*</span></label>
                        <input type="text" name="invoice_number" class="form-control" value="{{ old('invoice_number', $suggestedNumber) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">{{ __('Supplier Invoice #') }}</label>
                        <input type="text" name="supplier_invoice_number" class="form-control" value="{{ $value('supplier_invoice_number') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ __('Supplier') }} <span class="text-danger" id="pi_supplier_required_mark">*</span></label>
                        <select name="supplier_id" id="pi_supplier_id" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('Select Supplier') }}" required>
                            <option value="">{{ __('Select Supplier') }}</option>
                            @foreach($suppliers as $sup)
                                <option value="{{ $sup->id }}" @selected($value('supplier_id') == $sup->id)>{{ $sup->code }} — {{ $sup->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">{{ __('Invoice Date') }} <span class="text-danger">*</span></label>
                        <input type="date" name="invoice_date" class="form-control" value="{{ old('invoice_date', ($invoice?->invoice_date ?? now())->toDateString()) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">{{ __('Due Date') }}</label>
                        <input type="date" name="due_date" class="form-control" value="{{ old('due_date', $invoice?->due_date?->toDateString()) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">{{ __('Payment Type') }} <span class="text-danger">*</span></label>
                        <select name="payment_type" id="pi_payment_type" class="form-select select2" data-control="select2" data-hide-search="true" required>
                            <option value="credit" @selected($value('payment_type', 'credit') === 'credit')>{{ __('Credit (Supplier Payable)') }}</option>
                            <option value="cash" @selected($value('payment_type') === 'cash')>{{ __('Cash (Paid Immediately)') }}</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">{{ __('Default Warehouse') }}</label>
                        <select name="warehouse_id" id="pi_default_warehouse" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('Select Warehouse') }}">
                            <option value="">{{ __('Select Warehouse') }}</option>
                            @foreach($warehouses as $wh)
                                <option value="{{ $wh->id }}" @selected($value('warehouse_id') == $wh->id)>
                                    {{ $wh->translate($locale)?->name ?? $wh->translate('ar')?->name ?? ('#' . $wh->id) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-6 d-none" id="pi_cash_account_wrapper">
                        <label class="form-label fw-semibold">{{ __('Cash / Bank Account (Optional Override)') }}</label>
                        <select name="payment_account_id" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('Use Default from Routing Settings') }}">
                            <option value="">{{ __('Use Default from Routing Settings') }}</option>
                            @foreach($cashAccounts as $acc)
                                <option value="{{ $acc->id }}">{{ $accLabel($acc) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ __('Credit Account') }} <small class="text-muted">({{ __('auto, editable') }})</small></label>
                        <select name="credit_account_id" id="pi_credit_account" class="form-select select2" data-control="select2" data-allow-clear="false">
                            @foreach($postingAccounts as $acc)
                                <option value="{{ $acc->id }}" @selected($value('credit_account_id') == $acc->id)>{{ $accLabel($acc) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ __('Cost Center (Optional)') }}</label>
                        <select name="cost_center_id" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('None') }}">
                            <option value="">{{ __('None') }}</option>
                            @foreach($costCenters as $cc)
                                <option value="{{ $cc->id }}" @selected($value('cost_center_id') == $cc->id)>{{ $cc->code }} — {{ $cc->translate($locale)?->name ?? $cc->translate('ar')?->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Invoice Items -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header border-bottom py-3 d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="card-title mb-0 fw-bold">{{ __('Invoice Items') }}</h6>
                    <small class="text-muted">{{ __('Posting the invoice adds the items to the stock, and the fixed assets to the asset register.') }}</small>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddItemRow">
                    <i class="icon-base bx bx-plus me-1"></i> {{ __('Add Line') }}
                </button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table align-middle mb-0" id="invoiceItemsTable">
                        <thead class="table-light">
                            <tr>
                                <th style="min-width:260px">{{ __('Inventory Item') }} <span class="text-danger">*</span></th>
                                <th style="min-width:200px">{{ __('Warehouse') }}</th>
                                <th style="min-width:240px">{{ __('Account') }} <small class="text-muted">({{ __('auto, editable') }})</small></th>
                                <th style="width:120px">{{ __('Qty') }}</th>
                                <th style="width:140px">{{ __('Unit Price') }}</th>
                                <th style="width:140px" class="text-end">{{ __('Line Total') }}</th>
                                <th style="width:50px"></th>
                            </tr>
                        </thead>
                        <tbody id="itemsTableBody">
                            <!-- Initial row added via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-transparent border-top p-4">
                <div class="row g-3 align-items-end justify-content-between">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ __('Notes') }}</label>
                        <textarea name="notes" rows="2" class="form-control">{{ $value('notes') }}</textarea>
                    </div>
                    <div class="col-md-5">
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">{{ __('Subtotal') }}:</span>
                            <strong id="summarySubtotal">0.000 {{ $currency }}</strong>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="text-muted">{{ __('Earned Discount') }}:</span>
                            <input type="number" step="0.001" min="0" name="discount_amount" id="pi_discount_amount" class="form-control form-control-sm text-end" style="width: 140px;" value="{{ (float) $value('discount_amount', 0) }}">
                        </div>
                        <div class="d-flex justify-content-between border-top pt-2">
                            <span class="fw-bold fs-6">{{ __('Net Total') }}:</span>
                            <strong class="fs-5 text-primary" id="summaryTotal">0.000 {{ $currency }}</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Journal entry preview -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header border-bottom py-3 d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="card-title mb-0 fw-bold">{{ __('Journal Entry Preview') }}</h6>
                    <small class="text-muted">{{ __('The entry is made when the invoice is posted. You can change any account above.') }}</small>
                </div>
                <span class="badge bg-label-success" id="jePreviewBalance">{{ __('Balanced') }}</span>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>{{ __('Account') }}</th>
                            <th class="text-end" style="width:160px">{{ __('Debit') }}</th>
                            <th class="text-end" style="width:160px">{{ __('Credit') }}</th>
                        </tr>
                    </thead>
                    <tbody id="jePreviewBody"></tbody>
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td>{{ __('Total') }}</td>
                            <td class="text-end" id="jePreviewDebit">0.000</td>
                            <td class="text-end" id="jePreviewCredit">0.000</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('inventory.purchases.index', ['entity_id' => $selectedEntity->id]) }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
            <button type="submit" class="btn btn-primary px-4 shadow-sm">
                <i class="icon-base bx bx-save me-1"></i>
                {{ __('Save Draft') }}
            </button>
        </div>
    </form>
@endif
@endsection

@section('page-script')
@php
    $itemsOptionsHtml = '<option value="">' . e(__('Select Item')) . '</option>';
    foreach ($items as $it) {
        $n = $it->translate($locale)?->name ?? $it->translate('ar')?->name ?? $it->code;
        $itemsOptionsHtml .= '<option value="' . $it->id . '" data-price="' . (float)$it->cost_price . '">' . e($it->code . ' — ' . $n) . '</option>';
    }
    $warehousesOptionsHtml = '<option value="">' . e(__('Default Warehouse')) . '</option>';
    foreach ($warehouses as $wh) {
        $n = $wh->translate($locale)?->name ?? $wh->translate('ar')?->name ?? ('#' . $wh->id);
        $warehousesOptionsHtml .= '<option value="' . $wh->id . '">' . e($n) . '</option>';
    }
    $formItems = array_values((array) old('items', $invoice ? $invoice->items->map(fn ($line) => [
        ...$line->only(['item_id', 'warehouse_id', 'expense_account_id']),
        'quantity' => (float) $line->quantity,
        'unit_price' => (float) $line->unit_price,
    ])->all() : []));
    $accountsOptionsHtml = '';
    $accountNames = [];
    foreach ($postingAccounts as $acc) {
        $accountNames[$acc->id] = $accLabel($acc);
        $accountsOptionsHtml .= '<option value="' . $acc->id . '">' . e($accountNames[$acc->id]) . '</option>';
    }
@endphp
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    const currency = "{{ $currency }}";
    const itemsOptions = @json($itemsOptionsHtml);
    const warehousesOptions = @json($warehousesOptionsHtml);
    let rowIdx = 0;
    const accountsOptions = @json($accountsOptionsHtml);
    const accountNames = @json((object) $accountNames);
    const defaults = @json($accountDefaults);
    const discountAccountLabel = @json(__('Earned Discount'));

    function paymentType() { return $ ? $('#pi_payment_type').val() : 'credit'; }

    // Order: asset category → item → category → warehouse (line, then header) → posting rule.
    function defaultLineAccount(tr) {
        const itemId = $(tr).find('.js-item-select').val();
        const whId = $(tr).find('.js-wh-select').val() || $('#pi_default_warehouse').val();
        if (itemId && defaults.assets[itemId]) return defaults.assets[itemId];
        if (itemId && defaults.items[itemId]) return defaults.items[itemId];
        const catId = itemId ? defaults.itemCategory[itemId] : null;
        if (catId && defaults.categories[catId]) return defaults.categories[catId];
        if (whId && defaults.warehouses[whId]) return defaults.warehouses[whId];
        return defaults.debit[paymentType()] || '';
    }

    function applyLineDefault(tr) {
        const sel = $(tr).find('.js-account-select');
        if (sel.data('manual')) return;
        sel.val(String(defaultLineAccount(tr) || '')).trigger('change.select2');
        renderPreview();
    }

    function renderPreview() {
        const body = document.getElementById('jePreviewBody');
        if (!body) return;
        const debits = {};
        let subtotal = 0;
        document.querySelectorAll('#itemsTableBody tr').forEach(tr => {
            const total = (parseFloat(tr.querySelector('.js-qty')?.value || 0) || 0) * (parseFloat(tr.querySelector('.js-price')?.value || 0) || 0);
            if (total <= 0) return;
            const acc = $(tr).find('.js-account-select').val() || '';
            debits[acc] = (debits[acc] || 0) + total;
            subtotal += total;
        });
        const discount = Math.min(subtotal, parseFloat(document.getElementById('pi_discount_amount')?.value || 0) || 0);
        const creditAcc = $('#pi_credit_account').val();
        const rows = [];
        Object.keys(debits).forEach(acc => rows.push([accountNames[acc] || '—', debits[acc], 0]));
        if (subtotal > 0) rows.push([accountNames[creditAcc] || '—', 0, subtotal - discount]);
        if (discount > 0) rows.push([discountAccountLabel, 0, discount]);
        const esc = t => String(t).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
        body.innerHTML = rows.map(r => `<tr><td>${esc(r[0])}</td><td class="text-end">${r[1] ? r[1].toFixed(3) : ''}</td><td class="text-end">${r[2] ? r[2].toFixed(3) : ''}</td></tr>`).join('');
        const dr = rows.reduce((a, r) => a + r[1], 0), cr = rows.reduce((a, r) => a + r[2], 0);
        document.getElementById('jePreviewDebit').textContent = dr.toFixed(3);
        document.getElementById('jePreviewCredit').textContent = cr.toFixed(3);
        const ok = Math.abs(dr - cr) < 0.0005;
        const badge = document.getElementById('jePreviewBalance');
        badge.className = 'badge ' + (ok ? 'bg-label-success' : 'bg-label-danger');
        badge.textContent = ok ? @json(__('Balanced')) : @json(__('Not balanced'));
    }
    if ($) {
        $('#header_entity_id').on('change', function () {
            $('#entitySwitchForm').trigger('submit');
        });

        function syncPaymentType() {
            const isCash = $('#pi_payment_type').val() === 'cash';
            const credit = $('#pi_credit_account');
            if (!credit.data('manual') && defaults.credit[isCash ? 'cash' : 'credit']) {
                credit.val(String(defaults.credit[isCash ? 'cash' : 'credit'])).trigger('change.select2');
            }
            document.querySelectorAll('#itemsTableBody tr').forEach(applyLineDefault);
            if (isCash) {
                $('#pi_supplier_id').prop('required', false);
                $('#pi_supplier_required_mark').addClass('d-none');
            } else {

                $('#pi_supplier_id').prop('required', true);
                $('#pi_supplier_required_mark').removeClass('d-none');
            }
        }
        $('#pi_payment_type').on('change', syncPaymentType);
        $('#pi_credit_account').on('select2:select', function () { $(this).data('manual', true); });
        $('#pi_credit_account').on('change', renderPreview);
        $('#pi_default_warehouse').on('change', function () { document.querySelectorAll('#itemsTableBody tr').forEach(applyLineDefault); });
    }

    function recalcTotals() {
        let subtotal = 0;
        document.querySelectorAll('#itemsTableBody tr').forEach(tr => {
            const qty = parseFloat(tr.querySelector('.js-qty')?.value || 0) || 0;
            const price = parseFloat(tr.querySelector('.js-price')?.value || 0) || 0;
            const lineTotal = qty * price;
            subtotal += lineTotal;
            tr.querySelector('.js-line-total').textContent = lineTotal.toFixed(3);
        });
        const discount = parseFloat(document.getElementById('pi_discount_amount')?.value || 0) || 0;
        const net = Math.max(0, subtotal - discount);
        document.getElementById('summarySubtotal').textContent = subtotal.toFixed(3) + ' ' + currency;
        document.getElementById('summaryTotal').textContent = net.toFixed(3) + ' ' + currency;
        renderPreview();
    }

    function addRow(data = {}) {
        const idx = rowIdx++;
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                <select name="items[${idx}][item_id]" class="form-select form-select-sm select2 js-item-select" data-control="select2" required>
                    ${itemsOptions}
                </select>
            </td>
            <td>
                <select name="items[${idx}][warehouse_id]" class="form-select form-select-sm select2 js-wh-select" data-control="select2" data-allow-clear="true">
                    ${warehousesOptions}
                </select>
            </td>
            <td>
                <select name="items[${idx}][expense_account_id]" class="form-select form-select-sm select2 js-account-select" data-control="select2" data-allow-clear="false">
                    ${accountsOptions}
                </select>
            </td>
            <td><input type="number" step="0.001" min="0.001" name="items[${idx}][quantity]" class="form-control form-control-sm js-qty" value="1" required></td>
            <td><input type="number" step="0.001" min="0" name="items[${idx}][unit_price]" class="form-control form-control-sm js-price" value="0" required></td>
            <td class="text-end fw-semibold js-line-total">0.000</td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-icon btn-label-danger js-remove-row"><i class="icon-base bx bx-trash"></i></button>
            </td>
        `;
        document.getElementById('itemsTableBody').appendChild(tr);

        const set = (selector, value) => { if (value !== undefined && value !== null && value !== '') tr.querySelector(selector).value = value; };
        set('.js-item-select', data.item_id);
        set('.js-wh-select', data.warehouse_id);
        set('.js-qty', data.quantity);
        set('.js-price', data.unit_price);

        if ($ && $.fn.select2) {
            $(tr).find('select.select2').each(function () {
                $(this).select2({ theme: 'bootstrap-5', width: '100%', dir: document.documentElement.dir || 'ltr' });
            });
            $(tr).find('.js-item-select').on('change', function () {
                const price = parseFloat($(this).find(':selected').data('price') || 0);
                if (price > 0) {
                    $(tr).find('.js-price').val(price);
                    recalcTotals();
                }
                applyLineDefault(tr);
            });
            $(tr).find('.js-wh-select').on('change', function () { applyLineDefault(tr); });
            // Once the user picks an account by hand, item/warehouse changes no longer overwrite it.
            $(tr).find('.js-account-select').on('select2:select', function () { $(this).data('manual', true); });
            $(tr).find('.js-account-select').on('change', renderPreview);
            // An account that differs from the default was picked by hand
            if (data.expense_account_id && String(data.expense_account_id) !== String(defaultLineAccount(tr))) {
                $(tr).find('.js-account-select').val(String(data.expense_account_id)).trigger('change.select2').data('manual', true);
            }
            applyLineDefault(tr);
        }

        tr.querySelector('.js-qty').addEventListener('input', recalcTotals);
        tr.querySelector('.js-price').addEventListener('input', recalcTotals);
        tr.querySelector('.js-remove-row').addEventListener('click', function () {
            if (document.querySelectorAll('#itemsTableBody tr').length > 1) {
                tr.remove();
                recalcTotals();
            }
        });
    }

    document.getElementById('btnAddItemRow')?.addEventListener('click', () => addRow());
    document.getElementById('pi_discount_amount')?.addEventListener('input', recalcTotals);
    const savedCredit = @json($value('credit_account_id'));
    if ($ && savedCredit && String(savedCredit) !== String(defaults.credit[paymentType()])) $('#pi_credit_account').data('manual', true);
    const oldItems = @json($formItems);
    oldItems.length ? oldItems.forEach(line => addRow(line)) : addRow();
    if ($) syncPaymentType();
    recalcTotals();
});
</script>
@endsection
