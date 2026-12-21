@extends('layouts/contentNavbarLayout')

@section('title', __('Academic Fees') . ' - ' . config('variables.templateName'))

@section('content')
<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ url('/') }}" class="text-muted fw-medium small">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);" class="text-muted fw-medium small">{{ __('Fees & Packages') }}</a></li>
                <li class="breadcrumb-item active text-primary fw-medium small">{{ __('Academic Fees') }}</li>
            </ol>
        </nav>
        <h4 class="fw-bold mb-0 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-money text-primary font-24"></i>
            <span>{{ __('Academic Fees') }}</span>
            <span class="badge bg-label-primary rounded-pill fs-6" id="totalFeesCount">{{ $totalCount }}</span>
        </h4>
    </div>

    @can('academic.fees.create')
    <div>
        <button type="button" id="btnAddFee" class="btn btn-primary d-flex align-items-center gap-2 shadow-sm">
            <i class="icon-base bx bx-plus font-18"></i>
            <span>{{ __('Add New Fee') }}</span>
        </button>
    </div>
    @endcan
</div>

<!-- Filters Card -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body py-3">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_nursery_id">{{ __('Nursery') }}</label>
                <select id="filter_nursery_id" class="form-select select2" data-placeholder="{{ __('All Nurseries') }}" data-allow-clear="true">
                    <option value="">{{ __('All Nurseries') }}</option>
                    @foreach ($nurseries as $nursery)
                        <option value="{{ $nursery->id }}">{{ $nursery->name }}</option>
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
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_semester_id">{{ __('Academic Period') }}</label>
                <select id="filter_semester_id" class="form-select select2" data-placeholder="{{ __('All Periods') }}" data-allow-clear="true">
                    <option value="">{{ __('All Periods') }}</option>
                    @foreach ($semesters as $sem)
                        <option value="{{ $sem->id }}">
                            {{ $sem->translate(app()->getLocale())?->title ?? $sem->translate('ar')?->title ?? $sem->translate('en')?->title ?? ('#' . $sem->id) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_stage_id">{{ __('Educational Stage') }}</label>
                <select id="filter_stage_id" class="form-select select2" data-placeholder="{{ __('All Stages') }}" data-allow-clear="true">
                    <option value="">{{ __('All Stages') }}</option>
                    @foreach ($stages as $stage)
                        <option value="{{ $stage->id }}">
                            {{ $stage->translate(app()->getLocale())?->title ?? $stage->translate('ar')?->title ?? $stage->translate('en')?->title ?? ('#' . $stage->id) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_status">{{ __('Status') }}</label>
                <select id="filter_status" class="form-select select2" data-placeholder="{{ __('All Statuses') }}" data-allow-clear="true">
                    <option value="">{{ __('All Statuses') }}</option>
                    <option value="1">{{ __('Active') }}</option>
                    <option value="0">{{ __('Inactive') }}</option>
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
        <table id="semesterFeesTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th class="text-center" style="width: 55px;">#</th>
                    <th>{{ __('Name') }}</th>
                    <th class="text-center">{{ __('Fee') }}</th>
                    <th class="text-center">{{ __('Academic Period') }}</th>
                    <th class="text-center">{{ __('Educational Stage') }}</th>
                    <th class="text-center">{{ __('Branch') }}</th>
                    <th class="text-center">{{ __('Nursery') }}</th>
                    <th class="text-center">{{ __('Date') }}</th>
                    <th class="text-center">{{ __('Status') }}</th>
                    <th>{{ __('Created By') }}</th>
                    <th class="text-center" style="width: 120px;">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<!-- Offcanvas: Add / Edit Academic Fee -->
<div class="offcanvas {{ app()->getLocale() === 'ar' ? 'offcanvas-start' : 'offcanvas-end' }} shadow-lg" tabindex="-1" id="feeOffcanvas" style="width: 520px; max-width: 95vw;">
    <div class="offcanvas-header border-bottom py-3 px-4">
        <h5 class="offcanvas-title fw-bold text-heading d-flex align-items-center gap-2 mb-0">
            <i class="icon-base bx bx-money text-primary"></i>
            <span id="feeOffcanvasTitle">{{ __('Add New') }}</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>

    <div class="offcanvas-body p-4">
        <form id="feeForm" method="POST" action="{{ route('academic.fees.store') }}">
            @csrf
            <input type="hidden" name="_method" id="feeFormMethod" value="POST">
            <input type="hidden" id="fee_id" value="">

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="fee_nursery_id">{{ __('Nursery') }} <span class="text-danger">*</span></label>
                <select name="nursery_id" id="fee_nursery_id" class="form-select select2" data-placeholder="{{ __('Select Nursery') }}" required>
                    <option value="">{{ __('Select Nursery') }}</option>
                    @foreach ($nurseries as $nursery)
                        <option value="{{ $nursery->id }}">{{ $nursery->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading" for="fee_branch_id">{{ __('Branch') }}</label>
                    <select name="branch_id" id="fee_branch_id" class="form-select select2" data-placeholder="{{ __('Select Branch') }}" data-allow-clear="true">
                        <option value="">{{ __('Select Branch') }}</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading" for="fee_semester_id">{{ __('Academic Period') }}</label>
                    <select name="semester_id" id="fee_semester_id" class="form-select select2" data-placeholder="{{ __('Select Academic Period') }}" data-allow-clear="true">
                        <option value="">{{ __('Select Academic Period') }}</option>
                        @foreach ($semesters as $sem)
                            <option value="{{ $sem->id }}">
                                {{ $sem->translate(app()->getLocale())?->title ?? $sem->translate('ar')?->title ?? $sem->translate('en')?->title ?? ('#' . $sem->id) }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="fee_stage_id">{{ __('Educational Stage') }}</label>
                <select name="stage_id" id="fee_stage_id" class="form-select select2" data-placeholder="{{ __('Select Educational Stage') }}" data-allow-clear="true">
                    <option value="">{{ __('Select Educational Stage') }}</option>
                    @foreach ($stages as $stage)
                        <option value="{{ $stage->id }}">
                            {{ $stage->translate(app()->getLocale())?->title ?? $stage->translate('ar')?->title ?? $stage->translate('en')?->title ?? ('#' . $stage->id) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="fee_title_en">{{ __('Name [English]') }} <span class="text-danger">*</span></label>
                <input type="text" name="title_en" id="fee_title_en" class="form-control" maxlength="191" dir="ltr" required>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="fee_title_ar">{{ __('Name [Arabic]') }} <span class="text-danger">*</span></label>
                <input type="text" name="title_ar" id="fee_title_ar" class="form-control" maxlength="191" dir="rtl" required>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="fee_body_en">{{ __('Description [English]') }}</label>
                <textarea name="body_en" id="fee_body_en" rows="3" class="form-control" dir="ltr"></textarea>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="fee_body_ar">{{ __('Description [Arabic]') }}</label>
                <textarea name="body_ar" id="fee_body_ar" rows="3" class="form-control" dir="rtl"></textarea>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading" for="fee_amount">{{ __('Fee') }} <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0" name="fee" id="fee_amount" class="form-control" dir="ltr" required>
                </div>

                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading" for="fee_sort">{{ __('Sort Order') }} <span class="text-danger">*</span></label>
                    <input type="number" step="1" min="0" name="sort" id="fee_sort" class="form-control" value="0" dir="ltr" required>
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-semibold text-heading" for="fee_status">{{ __('Status') }}</label>
                <select name="status" id="fee_status" class="form-select select2" data-allow-clear="false">
                    <option value="1">{{ __('Active') }}</option>
                    <option value="0">{{ __('Inactive') }}</option>
                </select>
            </div>

            <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="offcanvas">{{ __('Cancel') }}</button>
                <button type="submit" id="btnSubmitFee" class="btn btn-primary d-flex align-items-center gap-1">
                    <i class="icon-base bx bx-check-square font-18"></i>
                    <span id="btnSubmitFeeLabel">{{ __('Add New') }}</span>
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
    const dataUrl = @json(route('academic.fees.data'));
    const storeUrl = @json(route('academic.fees.store'));
    const baseUrl = @json(url('academic/fees'));
    const offcanvasEl = document.getElementById('feeOffcanvas');
    const offcanvas = bootstrap.Offcanvas.getOrCreateInstance(offcanvasEl);

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
    });

    const table = $('#semesterFeesTable').DataTable({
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
                d.nursery_id  = $('#filter_nursery_id').val();
                d.branch_id   = $('#filter_branch_id').val();
                d.semester_id = $('#filter_semester_id').val();
                d.stage_id    = $('#filter_stage_id').val();
                d.status      = $('#filter_status').val();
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
            { data: 'name_info', name: 'id', orderable: false, className: 'align-middle' },
            { data: 'fee_badge', name: 'fee', className: 'text-center align-middle' },
            { data: 'semester_badge', name: 'semester_id', orderable: false, className: 'text-center align-middle' },
            { data: 'stage_badge', name: 'stage_id', orderable: false, className: 'text-center align-middle' },
            { data: 'branch_badge', name: 'branch_id', orderable: false, className: 'text-center align-middle' },
            { data: 'nursery_badge', name: 'nursery_id', orderable: false, className: 'text-center align-middle' },
            { data: 'date_formatted', name: 'created_at', className: 'text-center align-middle' },
            { data: 'status_badge', name: 'status', className: 'text-center align-middle' },
            { data: 'created_by_name', name: 'created_by', orderable: false, className: 'align-middle' },
            { data: 'actions', name: 'actions', orderable: false, searchable: false, className: 'text-center align-middle' }
        ],
        order: [[7, 'desc']],
        drawCallback: function (settings) {
            if (settings.json && typeof settings.json.recordsFiltered !== 'undefined') {
                $('#totalFeesCount').text(settings.json.recordsFiltered);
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
    $('#filter_nursery_id, #filter_branch_id, #filter_semester_id, #filter_stage_id, #filter_status').on('change', function () {
        table.ajax.reload();
    });

    $('#btnResetFilters').on('click', function () {
        $('#filter_nursery_id, #filter_branch_id, #filter_semester_id, #filter_stage_id, #filter_status')
            .val('')
            .trigger('change.select2');
        table.search('').ajax.reload();
    });

    // Reset Offcanvas Form
    function resetFeeForm() {
        $('#feeForm')[0].reset();
        $('#feeForm').attr('action', storeUrl);
        $('#feeFormMethod').val('POST');
        $('#fee_id').val('');
        $('#feeOffcanvasTitle').text("{{ __('Add New') }}");
        $('#btnSubmitFeeLabel').text("{{ __('Add New') }}");
        $('#fee_nursery_id').val(@json($nurseries->count() === 1 ? $nurseries->first()->id : '')).trigger('change.select2');
        $('#fee_branch_id, #fee_semester_id, #fee_stage_id').val('').trigger('change.select2');
        $('#fee_status').val('1').trigger('change.select2');
        $('#fee_sort').val('0');
    }

    // Open Add Offcanvas
    $('#btnAddFee').on('click', function () {
        resetFeeForm();
        offcanvas.show();
    });

    // Open Edit Offcanvas
    $(document).on('click', '.btn-edit-fee', function () {
        const id = $(this).data('id');
        $.get(`${baseUrl}/${id}`, function (res) {
            if (!res.success) return;
            const d = res.data;
            $('#feeForm').attr('action', `${baseUrl}/${id}`);
            $('#feeFormMethod').val('PUT');
            $('#fee_id').val(d.id);
            $('#feeOffcanvasTitle').text("{{ __('Edit Academic Fee') }}");
            $('#btnSubmitFeeLabel').text("{{ __('Save Changes') }}");

            $('#fee_nursery_id').val(d.nursery_id || '').trigger('change.select2');
            $('#fee_branch_id').val(d.branch_id || '').trigger('change.select2');
            $('#fee_semester_id').val(d.semester_id || '').trigger('change.select2');
            $('#fee_stage_id').val(d.stage_id || '').trigger('change.select2');
            $('#fee_title_en').val(d.title_en || '');
            $('#fee_title_ar').val(d.title_ar || '');
            $('#fee_body_en').val(d.body_en || '');
            $('#fee_body_ar').val(d.body_ar || '');
            $('#fee_amount').val(d.fee ?? '');
            $('#fee_sort').val(d.sort ?? 0);
            $('#fee_status').val(String(d.status ?? 1)).trigger('change.select2');

            offcanvas.show();
        }).fail(function () {
            notifyError("{{ __('Failed to load academic fee details.') }}");
        });
    });

    // Submit Create / Update
    $('#feeForm').on('submit', function (e) {
        e.preventDefault();
        const btn = $('#btnSubmitFee').prop('disabled', true);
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

    // Duplicate
    $(document).on('click', '.btn-duplicate-fee', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: "{{ __('Duplicate this academic fee?') }}",
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: "{{ __('Yes, Duplicate') }}",
            cancelButtonText: "{{ __('Cancel') }}"
        }).then((result) => {
            if (!result.isConfirmed) return;
            $.post(`${baseUrl}/${id}/duplicate`, {}, function (res) {
                notifySuccess(res.message);
                table.ajax.reload(null, false);
            }).fail(function (xhr) {
                notifyError(xhr.responseJSON?.message || "{{ __('Failed to duplicate record.') }}");
            });
        });
    });

    // Toggle Status
    $(document).on('click', '.btn-toggle-fee-status', function () {
        const id = $(this).data('id');
        $.ajax({
            url: `${baseUrl}/${id}/toggle-status`,
            type: 'PATCH',
            success: function (res) {
                notifySuccess(res.message);
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                notifyError(xhr.responseJSON?.message || "{{ __('Failed to update status.') }}");
            }
        });
    });

    // Delete
    $(document).on('click', '.btn-delete-fee', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: "{{ __('Delete this academic fee?') }}",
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
});
</script>
@endsection
