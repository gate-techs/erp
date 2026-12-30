@extends('layouts/contentNavbarLayout')

@section('title', $type->label() . ' ' . $voucher['number'] . ' - ' . config('variables.templateName'))

@php
    $screen = $type->screen();
    $isReceipt = $type->value === 'receipt';
    $facts = array_filter([
        $isReceipt ? __('Received from') : __('Paid to') => $voucher['party'],
        __('Party type') => $voucher['party_type'],
        __('Date') => $voucher['date'],
        __('Cash / bank account') => $voucher['money_account'],
        __('Collection commission') => $voucher['commission'] ? number_format($voucher['commission'], 3) : null,
        __('Net into the account') => $voucher['commission'] ? number_format($voucher['amount'] - $voucher['commission'], 3) : null,
        __('Cost Center') => $voucher['cost_center'],
        __('Reference') => $voucher['reference'],
        __('Prepared by') => $voucher['created_by'],
        __('Posted by') => $voucher['posted_by'],
        __('Notes') => $voucher['notes'],
    ]);
@endphp

@section('content')
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ $type->label() }} <span dir="ltr">{{ $voucher['number'] }}</span> @include('accounting::vouchers._status')</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route("{$screen}.index") }}">{{ $type->pluralLabel() }}</a></li>
                <li class="breadcrumb-item active" dir="ltr">{{ $voucher['number'] }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
        @if($voucher['is_draft'])
            @can("{$screen}.post")
                <form method="POST" action="{{ route("{$screen}.post", $voucher['id']) }}" onsubmit="this.querySelector('button').disabled = true">
                    @csrf
                    <button type="submit" class="btn btn-success"><i class="bx bx-check-double me-1"></i> {{ __('Review and post') }}</button>
                </form>
            @endcan
            @can("{$screen}.create")
                <a href="{{ route("{$screen}.edit", $voucher['id']) }}" class="btn btn-label-primary"><i class="bx bx-edit me-1"></i> {{ __('Edit') }}</a>
                <form method="POST" action="{{ route("{$screen}.destroy", $voucher['id']) }}" onsubmit="return confirm(this.dataset.question)" data-question="{{ __('Delete this draft?') }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-label-danger"><i class="bx bx-trash me-1"></i> {{ __('Delete') }}</button>
                </form>
            @endcan
        @elseif($voucher['can_be_reversed'])
            @can("{$screen}.reverse")
                <button type="button" class="btn btn-label-danger" data-bs-toggle="modal" data-bs-target="#reverseVoucher"><i class="bx bx-undo me-1"></i> {{ __('Cancel the voucher') }}</button>
            @endcan
        @endif
        <x-accounting::report-print-button :route="$screen . '.print'" :parameters="['id' => $voucher['id']]" :templates="$printTemplates" :label="__('Print Voucher')" :permission="$screen . '.view'" />
    </div>
</div>

@include('accounting::vouchers._alerts')

@if($voucher['is_draft'])
    <div class="alert alert-warning" role="status">{{ __('This voucher is a draft. It does not change the balances until it is posted.') }}</div>
@endif

<div class="row g-4">
    <div class="col-12 col-lg-5">
        <div class="card shadow-sm border-0 h-100"><div class="card-body">
            <div class="text-muted small">{{ __('Amount') }}</div>
            <div class="h3 fw-bold mb-1 {{ $isReceipt ? 'text-success' : 'text-danger' }}"><span dir="ltr">{{ number_format($voucher['amount'], 3) }}</span> <small>{{ $voucher['currency'] }}</small></div>
            <div class="small text-muted mb-3">{{ \Modules\Accounting\Support\AmountInWords::of($voucher['amount'], $voucher['currency']) }}</div>
            <dl class="row mb-0">
                @foreach($facts as $label => $value)
                    <dt class="col-5 fw-normal text-muted">{{ $label }}</dt>
                    <dd class="col-7 mb-2 fw-semibold" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $value }}</dd>
                @endforeach
            </dl>
        </div></div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header py-3"><h6 class="fw-bold mb-0">{{ __('Paid for') }}</h6></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <tbody>
                        @foreach($voucher['documents'] as $document)
                            <tr>
                                <td>{{ $document['label'] }}@if($document['number'])<div class="small text-muted"><span dir="ltr">{{ $document['number'] }}</span></div>@endif</td>
                                <td class="text-end fw-semibold"><span dir="ltr">{{ number_format($document['amount'], 3) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-header py-3 d-flex align-items-center justify-content-between">
                <h6 class="fw-bold mb-0">{{ __('Journal Entry') }}</h6>
                @can('accounting.journal-entries.view')
                    <a href="{{ route('accounting.journal-entries.show', $entry->id) }}" class="btn btn-sm btn-label-secondary">{{ __('Open the entry') }}</a>
                @endcan
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>{{ __('Account') }}</th><th class="text-end">{{ __('Debit') }}</th><th class="text-end">{{ __('Credit') }}</th></tr></thead>
                    <tbody>
                        @foreach($entry->lines as $line)
                            <tr>
                                <td>{{ $line->account?->code }} - {{ $line->account?->name }}</td>
                                <td class="text-end"><span dir="ltr">{{ (float) $line->debit ? number_format($line->debit, 3) : '—' }}</span></td>
                                <td class="text-end"><span dir="ltr">{{ (float) $line->credit ? number_format($line->credit, 3) : '—' }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@if($voucher['can_be_reversed'])
    @can("{$screen}.reverse")
        <div class="modal fade" id="reverseVoucher" tabindex="-1" aria-labelledby="reverseVoucherTitle" aria-hidden="true">
            <div class="modal-dialog">
                <form method="POST" action="{{ route("{$screen}.reverse", $voucher['id']) }}" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="reverseVoucherTitle">{{ __('Cancel the voucher') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted">{{ __('A reversing entry is made, and what the voucher paid is due again.') }}</p>
                        <label class="form-label" for="reverse_date">{{ __('Date') }}</label>
                        <input type="date" id="reverse_date" name="entry_date" class="form-control mb-3" min="{{ $voucher['date'] }}" value="{{ max(today()->toDateString(), $voucher['date']) }}" required>
                        <label class="form-label" for="reverse_reason">{{ __('Reason') }}</label>
                        <textarea id="reverse_reason" name="reason" class="form-control" rows="2" maxlength="255" required></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
                        <button type="submit" class="btn btn-danger">{{ __('Cancel the voucher') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan
@endif
@endsection
