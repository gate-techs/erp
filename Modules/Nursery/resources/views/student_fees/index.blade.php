@extends('layouts/contentNavbarLayout')

@section('title', __('Student Fees') . ' - ' . config('variables.templateName'))

@section('content')
<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ url('/') }}" class="text-muted fw-medium small">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);" class="text-muted fw-medium small">{{ __('Fees & Packages') }}</a></li>
                <li class="breadcrumb-item active text-primary fw-medium small">{{ __('Student Fees') }}</li>
            </ol>
        </nav>
        <h4 class="fw-bold mb-0 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-receipt text-primary font-24"></i>
            <span>{{ __('Student Fees') }}</span>
            <span class="badge bg-label-primary rounded-pill fs-6" id="totalStudentFeesCount">{{ $totalCount }}</span>
        </h4>
    </div>

    @can('academic.student-fees.create')
    <div>
        <button type="button" id="btnAddStudentFee" class="btn btn-primary d-flex align-items-center gap-2 shadow-sm">
            <i class="icon-base bx bx-plus font-18"></i>
            <span>{{ __('Add New') }}</span>
        </button>
    </div>
    @endcan
</div>

<!-- Filters Card -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body py-3">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-sm-6 col-lg-4">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_student_id">{{ __('Student') }}</label>
                <select id="filter_student_id" class="form-select select2" data-placeholder="{{ __('All Students') }}" data-allow-clear="true">
                    <option value="">{{ __('All Students') }}</option>
                    @foreach ($students as $student)
                        <option value="{{ $student->id }}">{{ $student->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-sm-6 col-lg-4">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_semester_fee_id">{{ __('Academic Fees') }}</label>
                <select id="filter_semester_fee_id" class="form-select select2" data-placeholder="{{ __('All Academic Fees') }}" data-allow-clear="true">
                    <option value="">{{ __('All Academic Fees') }}</option>
                    @foreach ($semesterFees as $sf)
                        <option value="{{ $sf->id }}">{{ $sf->title }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_branch_id">{{ __('Branch') }}</label>
                <select id="filter_branch_id" class="form-select select2" data-placeholder="{{ __('All Branches') }}" data-allow-clear="true">
                    <option value="">{{ __('All Branches') }}</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                    @endforeach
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
        <table id="studentFeesTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th class="text-center" style="width: 55px;">#</th>
                    <th>{{ __('Student') }}</th>
                    <th>{{ __('Academic Fees') }}</th>
                    <th class="text-center">{{ __('Months Count') }}</th>
                    <th class="text-center">{{ __('Financial Payments') }}</th>
                    <th>{{ __('Created By') }}</th>
                    <th class="text-center" style="width: 110px;">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<!-- Offcanvas: Add / Edit Student Fee -->
<div class="offcanvas {{ app()->getLocale() === 'ar' ? 'offcanvas-start' : 'offcanvas-end' }} shadow-lg" tabindex="-1" id="studentFeeOffcanvas" style="width: 460px; max-width: 95vw;">
    <div class="offcanvas-header border-bottom py-3 px-4">
        <h5 class="offcanvas-title fw-bold text-heading d-flex align-items-center gap-2 mb-0">
            <i class="icon-base bx bx-receipt text-primary"></i>
            <span id="studentFeeOffcanvasTitle">{{ __('Add New') }}</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>

    <div class="offcanvas-body p-4">
        <form id="studentFeeForm" method="POST" action="{{ route('academic.student-fees.store') }}">
            @csrf
            <input type="hidden" name="_method" id="studentFeeFormMethod" value="POST">

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="sf_student_id">{{ __('Student') }} <span class="text-danger">*</span></label>
                <select name="student_id" id="sf_student_id" class="form-select select2" data-placeholder="{{ __('Select Student') }}" required>
                    <option value="">{{ __('Select Student') }}</option>
                    @foreach ($students as $student)
                        <option value="{{ $student->id }}">{{ $student->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="sf_semester_fee_id">{{ __('Academic Fees') }} <span class="text-danger">*</span></label>
                <select name="semester_fee_id" id="sf_semester_fee_id" class="form-select select2" data-placeholder="{{ __('Select Academic Fee') }}" required>
                    <option value="">{{ __('Select Academic Fee') }}</option>
                    @foreach ($semesterFees as $sf)
                        <option value="{{ $sf->id }}">{{ $sf->title }} ({{ number_format((float) $sf->fee, 0) }})</option>
                    @endforeach
                </select>
            </div>

            <div class="mb-4">
                <label class="form-label fw-semibold text-heading" for="sf_months_count">{{ __('Months Count') }} <span class="text-danger">*</span></label>
                <input type="number" step="1" min="1" max="60" name="months_count" id="sf_months_count" class="form-control" value="1" dir="ltr" required>
            </div>

            <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="offcanvas">{{ __('Cancel') }}</button>
                <button type="submit" id="btnSubmitStudentFee" class="btn btn-primary d-flex align-items-center gap-1">
                    <i class="icon-base bx bx-check-square font-18"></i>
                    <span id="btnSubmitStudentFeeLabel">{{ __('Add New') }}</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Financial Payments -->
<div class="modal fade" id="paymentsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold d-flex align-items-center gap-2">
                    <i class="icon-base bx bx-wallet text-success font-22"></i>
                    <span>{{ __('Financial Payments') }}</span>
                    <span id="pm_student_badge" class="badge bg-label-primary ms-1"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3 small text-muted" id="pm_fee_title"></div>

                <div class="table-responsive border rounded mb-4">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center">#</th>
                                <th>{{ __('Invoice Key') }}</th>
                                <th class="text-center">{{ __('Date') }}</th>
                                <th class="text-center">{{ __('Amount') }}</th>
                                <th class="text-center">{{ __('Payment Method') }}</th>
                                <th class="text-center">{{ __('Status') }}</th>
                            </tr>
                        </thead>
                        <tbody id="pm_payments_tbody"></tbody>
                    </table>
                </div>

                @can('academic.student-fees.payments.create')
                <form id="addPaymentForm" class="border rounded p-3 bg-light">
                    @csrf
                    <input type="hidden" id="pm_student_fee_id" value="">
                    <h6 class="fw-bold text-heading mb-3">{{ __('Add Payment') }}</h6>
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-sm-3">
                            <label class="form-label small fw-semibold">{{ __('Amount') }} <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0.01" name="amount" id="pm_amount" class="form-control" dir="ltr" required>
                        </div>
                        <div class="col-12 col-sm-3">
                            <label class="form-label small fw-semibold">{{ __('Date') }} <span class="text-danger">*</span></label>
                            <input type="date" name="payment_date" id="pm_date" class="form-control js-flatpickr-date" value="{{ now()->toDateString() }}" required>
                        </div>
                        <div class="col-12 col-sm-3">
                            <label class="form-label small fw-semibold">{{ __('Payment Method') }}</label>
                            <select name="payment_method" id="pm_method" class="form-select">
                                <option value="Cash">{{ __('Cash') }}</option>
                                <option value="KNET">KNET</option>
                                <option value="Bank Transfer">{{ __('Bank Transfer') }}</option>
                            </select>
                        </div>
                        <div class="col-12 col-sm-3">
                            <label class="form-label small fw-semibold">{{ __('Status') }}</label>
                            <select name="payment_status" id="pm_status" class="form-select">
                                <option value="PAID">{{ __('Paid') }}</option>
                                <option value="UNPAID">{{ __('Unpaid') }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="mt-3 text-end">
                        <button type="submit" id="btnAddPayment" class="btn btn-sm btn-success">
                            <i class="icon-base bx bx-plus me-1"></i>{{ __('Save Payment') }}
                        </button>
                    </div>
                </form>
                @endcan
            </div>
        </div>
    </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    const dataUrl = @json(route('academic.student-fees.data'));
    const storeUrl = @json(route('academic.student-fees.store'));
    const baseUrl = @json(url('academic/student-fees'));
    const offcanvas = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('studentFeeOffcanvas'));
    const paymentsModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('paymentsModal'));

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
    });

    const table = $('#studentFeesTable').DataTable({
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
                d.student_id      = $('#filter_student_id').val();
                d.semester_fee_id = $('#filter_semester_fee_id').val();
                d.branch_id       = $('#filter_branch_id').val();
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
            { data: 'student_name', name: 'student_id', orderable: false, className: 'align-middle' },
            { data: 'semester_fee_badge', name: 'semester_fee_id', orderable: false, className: 'align-middle' },
            { data: 'months_badge', name: 'months_count', className: 'text-center align-middle' },
            { data: 'payments_badge', name: 'payments_count', orderable: false, searchable: false, className: 'text-center align-middle' },
            { data: 'created_by_name', name: 'created_by', orderable: false, className: 'align-middle' },
            { data: 'actions', name: 'actions', orderable: false, searchable: false, className: 'text-center align-middle' }
        ],
        order: [[0, 'desc']],
        drawCallback: function (settings) {
            if (settings.json && typeof settings.json.recordsFiltered !== 'undefined') {
                $('#totalStudentFeesCount').text(settings.json.recordsFiltered);
            }
        }
    });

    function notifySuccess(msg) {
        Swal.fire({ icon: 'success', title: "{{ __('Success') }}", text: msg, timer: 1800, showConfirmButton: false });
    }

    function notifyError(msg) {
        Swal.fire({ icon: 'error', title: "{{ __('Error') }}", text: msg });
    }

    // Filters
    $('#filter_student_id, #filter_semester_fee_id, #filter_branch_id').on('change', function () {
        table.ajax.reload();
    });

    $('#btnResetFilters').on('click', function () {
        $('#filter_student_id, #filter_semester_fee_id, #filter_branch_id').val('').trigger('change.select2');
        table.search('').ajax.reload();
    });

    // Add New
    $('#btnAddStudentFee').on('click', function () {
        $('#studentFeeForm')[0].reset();
        $('#studentFeeForm').attr('action', storeUrl);
        $('#studentFeeFormMethod').val('POST');
        $('#studentFeeOffcanvasTitle').text("{{ __('Add New') }}");
        $('#btnSubmitStudentFeeLabel').text("{{ __('Add New') }}");
        $('#sf_student_id, #sf_semester_fee_id').val('').trigger('change.select2');
        $('#sf_months_count').val('1');
        offcanvas.show();
    });

    // Edit
    $(document).on('click', '.btn-edit-student-fee', function () {
        const id = $(this).data('id');
        $.get(`${baseUrl}/${id}`, function (res) {
            if (!res.success) return;
            const d = res.data;
            $('#studentFeeForm').attr('action', `${baseUrl}/${id}`);
            $('#studentFeeFormMethod').val('PUT');
            $('#studentFeeOffcanvasTitle').text("{{ __('Edit Student Fee') }}");
            $('#btnSubmitStudentFeeLabel').text("{{ __('Save Changes') }}");
            $('#sf_student_id').val(d.student_id || '').trigger('change.select2');
            $('#sf_semester_fee_id').val(d.semester_fee_id || '').trigger('change.select2');
            $('#sf_months_count').val(d.months_count || 1);
            offcanvas.show();
        }).fail(() => notifyError("{{ __('Failed to load student fee details.') }}"));
    });

    // Submit Create / Update
    $('#studentFeeForm').on('submit', function (e) {
        e.preventDefault();
        const btn = $('#btnSubmitStudentFee').prop('disabled', true);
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

    // Delete
    $(document).on('click', '.btn-delete-student-fee', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: "{{ __('Delete this student fee?') }}",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ea5455',
            confirmButtonText: "{{ __('Yes, Delete') }}",
            cancelButtonText: "{{ __('Cancel') }}"
        }).then((result) => {
            if (!result.isConfirmed) return;
            $.ajax({
                url: `${baseUrl}/${id}`,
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

    // View Payments Modal
    function loadPaymentsModal(id) {
        $.get(`${baseUrl}/${id}`, function (res) {
            if (!res.success) return;
            const d = res.data;
            $('#pm_student_fee_id').val(d.id);
            $('#pm_student_badge').text(d.student_name);
            $('#pm_fee_title').text(d.semester_fee);

            const tbody = $('#pm_payments_tbody').empty();
            if (!d.payments || d.payments.length === 0) {
                tbody.append(`<tr><td colspan="6" class="text-center text-muted py-3">{{ __('No payments recorded yet.') }}</td></tr>`);
            } else {
                d.payments.forEach((p, idx) => {
                    const badgeCls = p.is_paid ? 'bg-label-success' : 'bg-label-warning';
                    tbody.append(`<tr>
                        <td class="text-center">${idx + 1}</td>
                        <td class="font-monospace small">${p.invoice_key}</td>
                        <td class="text-center">${p.payment_date}</td>
                        <td class="text-center fw-bold">${p.amount}</td>
                        <td class="text-center">${p.payment_method}</td>
                        <td class="text-center"><span class="badge ${badgeCls}">${p.payment_status}</span></td>
                    </tr>`);
                });
            }
            paymentsModal.show();
        });
    }

    $(document).on('click', '.btn-view-payments', function () {
        loadPaymentsModal($(this).data('id'));
    });

    $('#addPaymentForm').on('submit', function (e) {
        e.preventDefault();
        const id = $('#pm_student_fee_id').val();
        if (!id) return;
        const btn = $('#btnAddPayment').prop('disabled', true);
        $.ajax({
            url: `${baseUrl}/${id}/payments`,
            type: 'POST',
            data: $(this).serialize(),
            success: function (res) {
                notifySuccess(res.message);
                $('#pm_amount').val('');
                loadPaymentsModal(id);
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                notifyError(xhr.responseJSON?.message || "{{ __('Failed to record payment.') }}");
            },
            complete: function () {
                btn.prop('disabled', false);
            }
        });
    });
});
</script>
@endsection
