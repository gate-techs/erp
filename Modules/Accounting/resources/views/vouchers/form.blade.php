@extends('layouts/contentNavbarLayout')

@php
    $screen = $type->screen();
    $isReceipt = $type->value === 'receipt';
    $title = $entry
        ? $type->label() . ' ' . $entry->entry_number
        : ($isReceipt ? __('New receipt voucher') : __('New payment voucher'));
    $value = fn (string $field) => old($field, $values[$field] ?? null);
    $partyType = $value('party_type');
    $lines = array_values((array) old('lines', $values['lines']));
    $form = [
        'type' => $type->value,
        'partyUrl' => route("{$screen}.party"),
        'studentsUrl' => route("{$screen}.students"),
        'invoicesUrl' => $isReceipt ? route("{$screen}.sales-invoices") : null,
        'entityId' => $entity?->id,
        'lines' => $lines,
        'commissions' => (object) $commissions,
        'accountId' => (int) $value('account_id') ?: null,
        'keepCostCenter' => $entry !== null || old('_token') !== null,
        'texts' => [
            'onAccount' => __('On account'),
            'student' => __('Name, code or civil ID...'),
            'invoice' => __('Invoice number or customer name...'),
            'failed' => __('The account could not be loaded. Choose the name again.'),
        ],
    ];
@endphp

@section('title', $title . ' - ' . config('variables.templateName'))

@section('content')
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ $title }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route("{$screen}.index") }}">{{ $type->pluralLabel() }}</a></li>
                <li class="breadcrumb-item active">{{ $title }}</li>
            </ol>
        </nav>
    </div>

    @if(!$entry && $entities->count() > 1)
        <form method="GET" action="{{ route("{$screen}.create") }}" style="min-width: 240px;">
            <select name="entity_id" id="voucher_entity" class="form-select select2" data-control="select2" aria-label="{{ __('Accounting Entity') }}">
                @foreach($entities as $option)
                    <option value="{{ $option->id }}" @selected($entity?->id === $option->id)>{{ $option->name }} ({{ $option->code }})</option>
                @endforeach
            </select>
        </form>
    @endif
</div>

@include('accounting::vouchers._alerts')

@if(!$entity)
    <div class="alert alert-info">{{ __('Please create an accounting entity first.') }}</div>
@else
<form method="POST" action="{{ $entry ? route("{$screen}.update", $entry->id) : route("{$screen}.store") }}" id="voucherForm">
    @csrf
    @if($entry) @method('PUT') @endif
    <input type="hidden" name="entity_id" value="{{ $entity->id }}">

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-12 col-md-3">
                    <label class="form-label fw-semibold" for="party_type">{{ $isReceipt ? __('Received from') : __('Paid to') }}</label>
                    <select name="party_type" id="party_type" class="form-select select2" data-control="select2" data-hide-search="true">
                        @foreach($partyTypes as $key => $label)
                            <option value="{{ $key }}" @selected($partyType === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-5" data-party="student">
                    <label class="form-label fw-semibold" for="party_student">{{ __('Student') }} <span class="text-danger">*</span></label>
                    <select name="party_id" id="party_student" class="form-select" data-placeholder="{{ __('Name, code or civil ID...') }}">
                        <option value=""></option>
                        @if($partyType === 'student' && $value('party_id'))
                            <option value="{{ $value('party_id') }}" selected>{{ $values['party_id'] == $value('party_id') ? $values['party_name'] : '#' . $value('party_id') }}</option>
                        @endif
                    </select>
                </div>
                <div class="col-12 col-md-5" data-party="supplier">
                    <label class="form-label fw-semibold" for="party_supplier">{{ __('Supplier') }} <span class="text-danger">*</span></label>
                    <select name="party_id" id="party_supplier" class="form-select select2" data-control="select2" data-placeholder="{{ __('Select Supplier') }}">
                        <option value=""></option>
                        @foreach($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected($partyType === 'supplier' && $value('party_id') == $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-5" data-party="customer">
                    <label class="form-label fw-semibold" for="party_name">{{ __('Party name') }} <span class="text-danger">*</span></label>
                    <input type="text" name="party_name" id="party_name" class="form-control" maxlength="191" value="{{ $partyType === 'customer' ? $value('party_name') : '' }}">
                </div>
                @if($isReceipt)
                    <div class="col-12 col-md-6" data-party="customer">
                        <label class="form-label fw-semibold" for="party_customer">{{ __('Sales invoice it pays') }}</label>
                        <select name="sales_invoice_id" id="party_customer" class="form-select" aria-describedby="salesInvoiceHelp">
                            <option value=""></option>
                            @if($partyType === 'customer' && $value('sales_invoice_id'))
                                <option value="{{ $value('sales_invoice_id') }}" selected>{{ $lines[0]['document'] ?? '#' . $value('sales_invoice_id') }}</option>
                            @endif
                        </select>
                        <div class="form-text" id="salesInvoiceHelp">{{ __('Leave it empty when the money is not for a sales invoice.') }}</div>
                    </div>
                @endif

                <div class="col-12 col-md-4">
                    <label class="form-label fw-semibold" for="entry_date">{{ __('Date') }} <span class="text-danger">*</span></label>
                    <input type="text" name="entry_date" id="entry_date" class="form-control js-flatpickr-date" value="{{ $value('entry_date') }}" autocomplete="off" required>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label fw-semibold" for="cash_account_id">{{ $isReceipt ? __('Received in (cash or bank)') : __('Paid from (cash or bank)') }} <span class="text-danger">*</span></label>
                    <select name="cash_account_id" id="cash_account_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('Choose the cash or bank account') }}" required>
                        <option value=""></option>
                        @foreach($cashAccounts as $cash)
                            <option value="{{ $cash->id }}" @selected($value('cash_account_id') == $cash->id)>{{ $cash->code }} - {{ $cash->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label fw-semibold" for="reference">{{ __('Transfer or check number') }}</label>
                    <input type="text" name="reference" id="reference" class="form-control" maxlength="100" value="{{ $value('reference') }}">
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label fw-semibold" for="voucher_cost_center">{{ __('Cost Center') }}</label>
                    @include('accounting::cost-centers._select', ['id' => 'voucher_cost_center', 'selected' => $value('cost_center_id')])
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h6 class="fw-bold mb-0">{{ __('Amount') }}
                <span class="spinner-border spinner-border-sm text-primary ms-2" role="status" id="partyLoading" hidden><span class="visually-hidden">{{ __('Loading...') }}</span></span>
            </h6>
            <div class="small" id="partyFacts" hidden>
                <span data-fact="balance">{{ $isReceipt ? __('Balance due in the books') : __('Balance in the books') }}: <strong dir="ltr"></strong></span>
                <span data-fact="refundable" class="ms-3">{{ __('Can be refunded') }}: <strong dir="ltr"></strong></span>
                <span data-fact="refunded" class="ms-3">{{ __('Refunded before with vouchers') }}: <strong dir="ltr"></strong></span>
            </div>
        </div>
        <div class="card-body">
            <div class="alert alert-danger" id="partyError" role="alert" hidden></div>
            @unless($isReceipt)
                <div class="alert alert-info" data-party="student">{{ __('Refunds made before these screens are plain entries without the name of the student, so they are not counted here. Check them before you pay.') }}</div>
            @endunless

            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label fw-semibold" for="voucher_total">{{ $isReceipt ? __('Amount received') : __('Voucher amount') }} ({{ $entity->currency }}) <span class="text-danger">*</span></label>
                    <input type="number" id="voucher_total" class="form-control form-control-lg" min="0.001" step="0.001" inputmode="decimal" required>
                </div>
                <div class="col-12 col-md-8" data-account>
                    <label class="form-label fw-semibold" for="account_id">{{ $isReceipt ? __('Account it is recorded on') : __('Account it is charged to') }} <span class="text-danger">*</span></label>
                    <select name="account_id" id="account_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('Select Account') }}">
                        <option value=""></option>
                        @foreach($accounts as $account)
                            <option value="{{ $account->id }}" @if($refundAccounts->contains('id', $account->id)) data-refund @endif>{{ $account->code }} - {{ $account->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if($isReceipt)
                <div class="row g-3 mt-1">
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold" for="commission_amount">{{ __('Collection commission') }} ({{ $entity->currency }})</label>
                        <input type="number" name="commission_amount" id="commission_amount" class="form-control" min="0" step="0.001" inputmode="decimal" value="{{ $value('commission_amount') }}" aria-describedby="commissionHelp">
                        <div class="form-text" id="commissionHelp">{{ __('What the platform keeps. The whole amount is still paid by the student. Leave it empty for cash or a bank transfer.') }}</div>
                    </div>
                    <div class="col-12 col-md-8" id="commissionAccountBox" hidden>
                        <label class="form-label fw-semibold" for="commission_account_id">{{ __('Account of the commission') }} <span class="text-danger">*</span></label>
                        <select name="commission_account_id" id="commission_account_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('Select Account') }}">
                            <option value=""></option>
                            @foreach($accounts as $account)
                                <option value="{{ $account->id }}" @selected($value('commission_account_id') == $account->id)>{{ $account->code }} - {{ $account->name }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('Net into the account') }}: <strong dir="ltr" id="commissionNet"></strong></div>
                    </div>
                </div>
            @endif

            <div class="table-responsive mt-4" id="documentsBox" hidden>
                <table class="table align-middle mb-0">
                    <thead><tr>
                        <th>{{ $isReceipt ? __('Document') : __('Invoices') }}</th>
                        <th class="text-end">{{ __('Amount charged') }}</th>
                        <th class="text-end">{{ __('Paid before') }}</th>
                        <th class="text-end">{{ __('Remaining') }}</th>
                        <th style="width: 170px;">{{ __('In this voucher') }}</th>
                    </tr></thead>
                    <tbody id="documentRows"></tbody>
                </table>
            </div>

            <div class="mt-4">
                <label class="form-label fw-semibold" for="voucher_notes">{{ __('Notes') }}</label>
                <textarea name="notes" id="voucher_notes" class="form-control" rows="2" maxlength="1000">{{ $value('notes') }}</textarea>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="{{ $entry ? route("{$screen}.show", $entry->id) : route("{$screen}.index") }}" class="btn btn-label-secondary">{{ __('Cancel') }}</a>
        <button type="submit" class="btn btn-primary"><i class="bx bx-save me-1"></i> {{ __('Save Draft') }}</button>
    </div>
</form>
<script type="application/json" id="voucherData">{!! json_encode($form, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
@endif
@endsection

@section('page-script')
<script src="{{ asset('assets/js/voucher-form.js') }}?v={{ filemtime(public_path('assets/js/voucher-form.js')) }}"></script>
@endsection
