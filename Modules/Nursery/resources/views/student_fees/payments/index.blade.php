@extends('layouts/contentNavbarLayout')

@php
    $locale = app()->getLocale();
    $studentName = $studentFee->student?->name ?? ('#' . $studentFee->student_id);
    $feeTitle = $studentFee->semesterFee?->translate($locale)?->title
        ?? $studentFee->semesterFee?->translate('ar')?->title
        ?? $studentFee->semesterFee?->translate('en')?->title
        ?? '-';
@endphp

@section('title', __('Financial Payments') . ' - ' . $studentName . ' - ' . config('variables.templateName'))

@section('content')
<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ url('/') }}" class="text-muted fw-medium small">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('academic.student-fees.index') }}" class="text-muted fw-medium small">{{ __('Student Fees') }}</a></li>
                <li class="breadcrumb-item active text-primary fw-medium small">{{ __('Financial Payments') }}</li>
            </ol>
        </nav>
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('academic.student-fees.index') }}" class="btn btn-icon btn-sm btn-label-secondary rounded-circle" title="{{ __('Back') }}">
                <i class="icon-base bx bx-arrow-back font-18"></i>
            </a>
            <div>
                <h4 class="fw-bold mb-0 d-flex align-items-center gap-2">
                    <span>{{ __('Financial Payments') }}</span>
                    <span class="badge bg-label-primary rounded-pill fs-6" id="totalPaymentsCount">{{ $studentFee->payments_count ?? $studentFee->payments->count() }}</span>
                </h4>
                <small class="text-muted">{{ $studentName }} • {{ $feeTitle }}</small>
            </div>
        </div>
    </div>

    @can('academic.student-fees.payments.create')
    <div>
        <button type="button" id="btnAddPayment" class="btn btn-primary d-flex align-items-center gap-2 shadow-sm">
            <i class="icon-base bx bx-plus font-18"></i>
            <span>{{ __('Add Payment') }}</span>
        </button>
    </div>
    @endcan
</div>

<!-- Filters Card -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body py-3">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_is_paid">{{ __('Payment Status') }}</label>
                <select id="filter_is_paid" class="form-select select2" data-placeholder="{{ __('All Statuses') }}" data-allow-clear="true">
                    <option value="">{{ __('All Statuses') }}</option>
                    <option value="1">{{ __('Paid') }}</option>
                    <option value="0">{{ __('Unpaid') }}</option>
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-2">
                <button type="button" id="btnResetFilters" class="btn btn-label-secondary w-100">
                    <i class="icon-base bx bx-reset me-1"></i>{{ __('Reset Filters') }}
                </button>
            </div>
        </div>
    </div>
</div>

<!-- DataTable Card -->
<div class="card shadow-sm border-0">
    <div class="card-datatable table-responsive">
        <table id="feePaymentsTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th class="text-center" style="width: 55px;">#</th>
                    <th class="text-center">{{ __('Amount') }}</th>
                    <th class="text-center">{{ __('Payment Date') }}</th>
                    <th>{{ __('Invoice Key') }}</th>
                    <th>{{ __('Payment ID') }}</th>
                    <th>{{ __('Transaction ID') }}</th>
                    <th>{{ __('Reference ID') }}</th>
                    <th>{{ __('Track ID') }}</th>
                    <th class="text-center">{{ __('Payment Method') }}</th>
                    <th class="text-center">{{ __('Payment Status') }}</th>
                    <th>{{ __('Created By') }}</th>
                    <th class="text-center" style="width: 120px;">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<!-- Offcanvas: Add / Edit Payment -->
<div class="offcanvas {{ app()->getLocale() === 'ar' ? 'offcanvas-start' : 'offcanvas-end' }} shadow-lg" tabindex="-1" id="paymentOffcanvas" style="width: 480px; max-width: 95vw;">
    <div class="offcanvas-header border-bottom py-3 px-4">
        <h5 class="offcanvas-title fw-bold text-heading d-flex align-items-center gap-2 mb-0">
            <i class="icon-base bx bx-wallet text-primary"></i>
            <span id="paymentOffcanvasTitle">{{ __('Add Payment') }}</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>

    <div class="offcanvas-body p-4">
        <form id="paymentForm" method="POST" action="{{ route('academic.student-fees.payments.store', $studentFee->id) }}">
            @csrf
            <input type="hidden" name="_method" id="paymentFormMethod" value="POST">

            <div class="row g-2 mb-3">
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading" for="pay_amount">{{ __('Amount') }} <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0.01" name="amount" id="pay_amount" class="form-control" dir="ltr" required>
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading" for="pay_date">{{ __('Payment Date') }} <span class="text-danger">*</span></label>
                    <input type="date" name="payment_date" id="pay_date" class="form-control js-flatpickr-date" value="{{ now()->toDateString() }}" required>
                </div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading" for="pay_method">{{ __('Payment Method') }} <span class="text-danger">*</span></label>
                    <select name="payment_method" id="pay_method" class="form-select select2" data-allow-clear="false">
                        <option value="Cash">{{ __('Cash') }}</option>
                        <option value="KNET">KNET</option>
                        <option value="Bank Transfer">{{ __('Bank Transfer') }}</option>
                        <option value="Pending">Pending</option>
                        <option value="Imported">Imported</option>
                    </select>
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading" for="pay_status">{{ __('Payment Status') }} <span class="text-danger">*</span></label>
                    <select name="payment_status" id="pay_status" class="form-select select2" data-allow-clear="false">
                        <option value="PAID">{{ __('Paid') }}</option>
                        <option value="UNPAID">{{ __('Unpaid') }}</option>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="pay_invoice_key">{{ __('Invoice Key') }}</label>
                <input type="text" name="invoice_key" id="pay_invoice_key" class="form-control font-monospace" dir="ltr">
            </div>

            <div class="row g-2 mb-3">
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading" for="pay_payment_id">{{ __('Payment ID') }}</label>
                    <input type="text" name="payment_id" id="pay_payment_id" class="form-control font-monospace" dir="ltr">
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading" for="pay_transaction_id">{{ __('Transaction ID') }}</label>
                    <input type="text" name="transaction_id" id="pay_transaction_id" class="form-control font-monospace" dir="ltr">
                </div>
            </div>

            <div class="row g-2 mb-4">
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading" for="pay_ref_id">{{ __('Reference ID') }}</label>
                    <input type="text" name="ref_id" id="pay_ref_id" class="form-control font-monospace" dir="ltr">
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading" for="pay_track_id">{{ __('Track ID') }}</label>
                    <input type="text" name="track_id" id="pay_track_id" class="form-control font-monospace" dir="ltr">
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="offcanvas">{{ __('Cancel') }}</button>
                <button type="submit" id="btnSubmitPayment" class="btn btn-primary d-flex align-items-center gap-1">
                    <i class="icon-base bx bx-check-square font-18"></i>
                    <span id="btnSubmitPaymentLabel">{{ __('Save Payment') }}</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    const dataUrl = @json(route('academic.student-fees.payments.data', $studentFee->id));
    const storeUrl = @json(route('academic.student-fees.payments.store', $studentFee->id));
    const basePaymentsUrl = @json(url('academic/student-fees/' . $studentFee->id . '/payments'));
    const offcanvas = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('paymentOffcanvas'));

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
    });

    const table = $('#feePaymentsTable').DataTable({
        processing: true,
        serverSide: true,
        pageLength: 25,
        dom: '<"row mx-2 py-3"<"col-sm-12 col-md-6 d-flex align-items-center justify-content-center justify-content-md-start"l><"col-sm-12 col-md-6 d-flex align-items-center justify-content-center justify-content-md-end"f>>t<"row mx-2 py-3"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>',
        language: {
            search: "",
            searchPlaceholder: "{{ __('Search') }}...",
            lengthMenu: "_MENU_"
        },
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        ajax: {
            url: dataUrl,
            data: function (d) {
                d.is_paid = $('#filter_is_paid').val();
            }
        },
        columns: [
            {
                data: 'DT_RowIndex',
                name: 'DT_RowIndex',
                orderable: false,
                searchable: false,
                className: 'text-center align-middle',
                render: (data, type, row, meta) => `<strong class="text-muted">#${data || (meta.row + 1)}</strong>`
            },
            { data: 'amount_formatted', name: 'amount', className: 'text-center align-middle' },
            { data: 'payment_date_formatted', name: 'payment_date', className: 'text-center align-middle' },
            { data: 'invoice_key_formatted', name: 'invoice_key', className: 'align-middle' },
            { data: 'payment_id_formatted', name: 'payment_id', className: 'align-middle' },
            { data: 'transaction_id_formatted', name: 'transaction_id', className: 'align-middle' },
            { data: 'ref_id_formatted', name: 'ref_id', className: 'align-middle' },
            { data: 'track_id_formatted', name: 'track_id', className: 'align-middle' },
            { data: 'payment_method_formatted', name: 'payment_method', className: 'text-center align-middle' },
            { data: 'status_badge', name: 'is_paid', className: 'text-center align-middle' },
            { data: 'created_by_name', name: 'user_id', orderable: false, className: 'align-middle' },
            { data: 'actions', name: 'actions', orderable: false, searchable: false, className: 'text-center align-middle' }
        ],
        order: [[0, 'desc']],
        drawCallback: function (settings) {
            if (settings.json && typeof settings.json.recordsFiltered !== 'undefined') {
                $('#totalPaymentsCount').text(settings.json.recordsFiltered);
            }
        }
    });

    function notifySuccess(msg) {
        Swal.fire({ icon: 'success', title: "{{ __('Success') }}", text: msg, timer: 1800, showConfirmButton: false });
    }

    function notifyError(msg) {
        Swal.fire({ icon: 'error', title: "{{ __('Error') }}", text: msg });
    }

    $('#filter_is_paid').on('change', () => table.ajax.reload());
    $('#btnResetFilters').on('click', () => {
        $('#filter_is_paid').val('').trigger('change.select2');
        table.search('').ajax.reload();
    });

    function setDateValue(val) {
        const el = document.getElementById('pay_date');
        if (el && el._flatpickr) {
            el._flatpickr.setDate(val || '', true);
        } else {
            $('#pay_date').val(val || '');
        }
    }

    $('#btnAddPayment').on('click', function () {
        $('#paymentForm')[0].reset();
        $('#paymentForm').attr('action', storeUrl);
        $('#paymentFormMethod').val('POST');
        $('#paymentOffcanvasTitle').text("{{ __('Add Payment') }}");
        $('#btnSubmitPaymentLabel').text("{{ __('Save Payment') }}");
        setDateValue(@json(now()->toDateString()));
        $('#pay_method').val('Cash').trigger('change.select2');
        $('#pay_status').val('PAID').trigger('change.select2');
        offcanvas.show();
    });

    $(document).on('click', '.btn-edit-payment', function () {
        const paymentId = $(this).data('id');
        $.get(`${basePaymentsUrl}/${paymentId}/json`, function (res) {
            if (!res.success) return;
            const d = res.data;
            $('#paymentForm').attr('action', `${basePaymentsUrl}/${paymentId}`);
            $('#paymentFormMethod').val('PUT');
            $('#paymentOffcanvasTitle').text("{{ __('Edit Payment') }}");
            $('#btnSubmitPaymentLabel').text("{{ __('Save Changes') }}");

            $('#pay_amount').val(d.amount);
            setDateValue(d.payment_date);
            $('#pay_invoice_key').val(d.invoice_key);
            $('#pay_payment_id').val(d.payment_id);
            $('#pay_transaction_id').val(d.transaction_id);
            $('#pay_ref_id').val(d.ref_id);
            $('#pay_track_id').val(d.track_id);
            $('#pay_method').val(d.payment_method || 'Cash').trigger('change.select2');
            $('#pay_status').val(d.payment_status || 'UNPAID').trigger('change.select2');
            offcanvas.show();
        }).fail(() => notifyError("{{ __('Failed to load payment details.') }}"));
    });

    $('#paymentForm').on('submit', function (e) {
        e.preventDefault();
        const btn = $('#btnSubmitPayment').prop('disabled', true);
        $.ajax({
            url: $(this).attr('action'),
            type: 'POST',
            data: $(this).serialize(),
            success: function (res) {
                offcanvas.hide();
                notifySuccess(res.message);
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                const errs = xhr.responseJSON?.errors;
                const firstErr = errs ? Object.values(errs)[0][0] : (xhr.responseJSON?.message || "{{ __('Failed to save record.') }}");
                notifyError(firstErr);
            },
            complete: function () {
                btn.prop('disabled', false);
            }
        });
    });

    $(document).on('click', '.btn-delete-payment', function () {
        const paymentId = $(this).data('id');
        Swal.fire({
            title: "{{ __('Delete this payment?') }}",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ea5455',
            confirmButtonText: "{{ __('Yes, Delete') }}",
            cancelButtonText: "{{ __('Cancel') }}"
        }).then((result) => {
            if (!result.isConfirmed) return;
            $.ajax({
                url: `${basePaymentsUrl}/${paymentId}`,
                type: 'DELETE',
                success: function (res) {
                    notifySuccess(res.message);
                    table.ajax.reload(null, false);
                },
                error: function (xhr) {
                    notifyError(xhr.responseJSON?.message || "{{ __('Failed to delete record.') }}");
                }
            });
        });
    });
});
</script>
@endsection
