@extends('layouts/contentNavbarLayout')

@section('title', __('Parents') . ' - ' . config('variables.templateName'))

@section('content')
<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ url('/') }}" class="text-muted fw-medium small">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);" class="text-muted fw-medium small">{{ __('Student Affairs') }}</a></li>
                <li class="breadcrumb-item active text-primary fw-medium small">{{ __('Parents') }}</li>
            </ol>
        </nav>
        <h4 class="fw-bold mb-0 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-group text-primary font-24"></i>
            <span>{{ __('Parents') }}</span>
            <span class="badge bg-label-primary rounded-pill fs-6" id="totalParentsCount">{{ $totalCount }}</span>
        </h4>
    </div>

    <div class="d-flex gap-2">
        <button type="button" id="btnExportParents" class="btn btn-label-secondary d-flex align-items-center gap-2">
            <i class="icon-base bx bx-export font-18"></i><span>{{ __('Export') }}</span>
        </button>
        @can('academic.guardians.create')
        <button type="button" id="btnAddParent" class="btn btn-primary d-flex align-items-center gap-2 shadow-sm">
            <i class="icon-base bx bx-plus font-18"></i><span>{{ __('Add New Parent') }}</span>
        </button>
        @endcan
    </div>
</div>

<!-- Filters Card -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body py-3">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-sm-6 col-lg-3">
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
                        <option value="{{ $branch->id }}" data-nursery="{{ $branch->nursery_id }}">{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_date_from">{{ __('From') }}</label>
                <input type="date" id="filter_date_from" class="form-control">
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_date_to">{{ __('To') }}</label>
                <input type="date" id="filter_date_to" class="form-control">
            </div>
            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_status">{{ __('Status') }}</label>
                <select id="filter_status" class="form-select select2" data-placeholder="{{ __('All Statuses') }}" data-allow-clear="true">
                    <option value="">{{ __('All Statuses') }}</option>
                    <option value="1">{{ __('Active') }}</option>
                    <option value="0">{{ __('Inactive') }}</option>
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-1">
                <button type="button" id="btnResetFilters" class="btn btn-label-secondary w-100" title="{{ __('Reset Filters') }}">
                    <i class="icon-base bx bx-reset"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- DataTable Card -->
<div class="card shadow-sm border-0">
    <div class="card-datatable table-responsive">
        <table id="parentsTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th class="text-center" style="width: 55px;">#</th>
                    <th>{{ __('Name') }}</th>
                    <th>{{ __('Email') }}</th>
                    <th class="text-center">{{ __('Phone Number') }}</th>
                    <th class="text-center">{{ __('Students Count') }}</th>
                    <th class="text-center">{{ __('Branch') }}</th>
                    <th class="text-center">{{ __('Nursery') }}</th>
                    <th class="text-center">{{ __('Date') }}</th>
                    <th class="text-center">{{ __('Status') }}</th>
                    <th class="text-center">{{ __('Added By') }}</th>
                    <th class="text-center" style="width: 120px;">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<!-- Add / Edit Offcanvas -->
<div class="offcanvas {{ app()->getLocale() === 'ar' ? 'offcanvas-start' : 'offcanvas-end' }} shadow-lg" tabindex="-1" id="parentOffcanvas" style="width: 420px; max-width: 95vw;">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title fw-bold" id="parentOffcanvasTitle">{{ __('Add New') }}</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body">
        <form id="parentForm" enctype="multipart/form-data" novalidate>
            <input type="hidden" id="parent_id" value="">

            <div class="d-flex align-items-center gap-3 mb-4">
                <div class="border rounded-circle overflow-hidden d-flex align-items-center justify-content-center bg-lighter flex-shrink-0" style="width:64px;height:64px;">
                    <img id="parent_avatar_preview" src="{{ $defaultAvatar }}" class="w-100 h-100" style="object-fit:contain;" alt="">
                </div>
                <div class="flex-grow-1">
                    <label class="form-label fw-semibold text-heading mb-1" for="parent_avatar">{{ __('Add New Image') }}</label>
                    <input type="file" name="avatar" id="parent_avatar" accept="image/*" class="form-control form-control-sm">
                    <div class="invalid-feedback" data-error="avatar"></div>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="parent_nursery_id">{{ __('Nursery') }} <span class="text-danger">*</span></label>
                <select name="nursery_id" id="parent_nursery_id" class="form-select select2" data-allow-clear="false">
                    <option value="">{{ __('Select Nursery') }}</option>
                    @foreach ($nurseries as $nursery)
                        <option value="{{ $nursery->id }}">{{ $nursery->name }}</option>
                    @endforeach
                </select>
                <div class="invalid-feedback" data-error="nursery_id"></div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="parent_branch_id">{{ __('Branch') }} <span class="text-danger">*</span></label>
                <select name="branch_id" id="parent_branch_id" class="form-select select2" data-allow-clear="false">
                    <option value="">{{ __('Select Branch') }}</option>
                </select>
                <div class="invalid-feedback" data-error="branch_id"></div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="parent_name">{{ __('Name') }} <span class="text-danger">*</span></label>
                <input type="text" name="name" id="parent_name" class="form-control" maxlength="191">
                <div class="invalid-feedback" data-error="name"></div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="parent_email">{{ __('Email') }} <span class="text-danger">*</span></label>
                <input type="email" name="email" id="parent_email" class="form-control" dir="ltr" maxlength="191">
                <div class="invalid-feedback" data-error="email"></div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="parent_mobile">{{ __('Phone Number') }} <span class="text-danger">*</span></label>
                <div class="input-group" dir="ltr">
                    <select name="country_code" id="parent_country_code" class="form-select flex-grow-0" style="width: 120px;">
                        @foreach ($countryCodes as $code => $flag)
                            <option value="{{ $code }}">{{ $flag }} {{ $code }}</option>
                        @endforeach
                    </select>
                    <input type="tel" name="mobile" id="parent_mobile" class="form-control" maxlength="15" inputmode="numeric">
                </div>
                <div class="invalid-feedback d-block" data-error="mobile"></div>
                <div class="invalid-feedback d-block" data-error="country_code"></div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="parent_password">{{ __('Password') }} <span class="text-danger" id="passwordRequiredMark">*</span></label>
                <div class="input-group input-group-merge">
                    <input type="password" name="password" id="parent_password" class="form-control" autocomplete="new-password" dir="ltr">
                    <span class="input-group-text cursor-pointer" id="togglePassword"><i class="icon-base bx bx-hide"></i></span>
                </div>
                <small class="text-muted d-none" id="passwordHint">{{ __('Leave empty to keep the current password.') }}</small>
                <div class="invalid-feedback d-block" data-error="password"></div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-semibold text-heading" for="parent_status">{{ __('Status') }}</label>
                <select name="status" id="parent_status" class="form-select select2" data-allow-clear="false">
                    <option value="1">{{ __('Active') }}</option>
                    <option value="0">{{ __('Inactive') }}</option>
                </select>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary d-flex align-items-center gap-2" id="btnSaveParent">
                    <i class="icon-base bx bx-check-square"></i><span id="btnSaveParentText">{{ __('Add New') }}</span>
                </button>
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="offcanvas">{{ __('Cancel') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    const baseUrl = @json(url('academic/parents'));
    const branchesUrl = @json(route('academic.parents.branches'));
    const offcanvas = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('parentOffcanvas'));
    const t = {
        addNew: @json(__('Add New')),
        edit: @json(__('Edit Parent')),
        save: @json(__('Save Changes')),
        selectBranch: @json(__('Select Branch')),
        success: @json(__('Success')),
        error: @json(__('Error')),
        deleted: @json(__('Deleted')),
        confirmDelete: @json(__('Delete this parent?')),
        yesDelete: @json(__('Yes, Delete')),
        cancel: @json(__('Cancel')),
        failed: @json(__('Something went wrong.')),
    };

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

    const currentFilters = () => ({
        nursery_id: $('#filter_nursery_id').val() || '',
        branch_id: $('#filter_branch_id').val() || '',
        status: $('#filter_status').val() ?? '',
        date_from: $('#filter_date_from').val(),
        date_to: $('#filter_date_to').val(),
    });

    const table = $('#parentsTable').DataTable({
        processing: true,
        serverSide: true,
        pageLength: 25,
        dom: '<"row mx-2 py-3"<"col-sm-12 col-md-6 d-flex align-items-center justify-content-center justify-content-md-start"l><"col-sm-12 col-md-6 d-flex align-items-center justify-content-center justify-content-md-end"f>>t<"row mx-2 py-3"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>',
        language: { search: '', searchPlaceholder: "{{ __('Search') }}...", lengthMenu: '_MENU_' },
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        ajax: { url: @json(route('academic.parents.data')), data: d => Object.assign(d, currentFilters()) },
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center align-middle',
              render: (data, type, row, meta) => `<strong class="text-muted">#${data || (meta.row + 1)}</strong>` },
            { data: 'name_formatted', name: 'users.name', className: 'align-middle' },
            { data: 'email', name: 'users.email', className: 'align-middle' },
            { data: 'phone_formatted', name: 'users.mobile', orderable: false, className: 'text-center align-middle' },
            { data: 'students_badge', name: 'students_count', searchable: false, className: 'text-center align-middle' },
            { data: 'branch_badge', name: 'users.branch_id', orderable: false, searchable: false, className: 'text-center align-middle' },
            { data: 'nursery_badge', name: 'users.nursery_id', orderable: false, searchable: false, className: 'text-center align-middle' },
            { data: 'date_formatted', name: 'users.created_at', searchable: false, className: 'text-center align-middle' },
            { data: 'status_badge', name: 'users.status', searchable: false, className: 'text-center align-middle' },
            { data: 'creator', name: 'creator_name', orderable: false, searchable: false, className: 'text-center align-middle' },
            { data: 'actions', name: 'actions', orderable: false, searchable: false, className: 'text-center align-middle' },
        ],
        order: [[7, 'desc']],
        drawCallback: function (settings) {
            if (settings.json && typeof settings.json.recordsFiltered !== 'undefined') {
                $('#totalParentsCount').text(settings.json.recordsFiltered);
            }
        }
    });

    // ---------- Filters ----------
    const allFilterBranches = $('#filter_branch_id option').clone();
    $('#filter_nursery_id').on('change', function () {
        const nurseryId = $(this).val();
        $('#filter_branch_id').empty().append(allFilterBranches.filter(function () {
            return !this.value || !nurseryId || String($(this).data('nursery')) === String(nurseryId);
        }).clone()).val('').trigger('change.select2');
        table.ajax.reload();
    });
    $('#filter_branch_id, #filter_status, #filter_date_from, #filter_date_to').on('change', () => table.ajax.reload());
    $('#btnResetFilters').on('click', () => {
        $('#filter_date_from, #filter_date_to').val('');
        $('#filter_status').val('').trigger('change.select2');
        $('#filter_nursery_id').val('').trigger('change.select2').trigger('change');
        table.search('').ajax.reload();
    });

    $('#btnExportParents').on('click', () => {
        const params = new URLSearchParams(currentFilters());
        window.location = `${baseUrl}/export?${params.toString()}`;
    });

    // ---------- Form helpers ----------
    function loadBranches(nurseryId, selected = '') {
        const $branch = $('#parent_branch_id').empty().append(`<option value="">${t.selectBranch}</option>`);
        $branch.trigger('change.select2');
        if (!nurseryId) return $.Deferred().resolve().promise();
        return $.get(branchesUrl, { nursery_id: nurseryId }, function (rows) {
            rows.forEach(b => $branch.append(new Option(b.name, b.id, false, String(b.id) === String(selected))));
            if (!selected && rows.length === 1) $branch.val(rows[0].id);
            $branch.trigger('change.select2');
        });
    }

    function clearErrors() {
        $('#parentForm .is-invalid').removeClass('is-invalid');
        $('#parentForm [data-error]').text('');
    }

    const defaultAvatar = @json($defaultAvatar);
    function setAvatarPreview(url) {
        $('#parent_avatar_preview').attr('src', url || defaultAvatar).css('object-fit', url ? 'cover' : 'contain');
    }

    function resetForm() {
        const form = document.getElementById('parentForm');
        form.reset();
        clearErrors();
        $('#parent_id').val('');
        setAvatarPreview(null);
        $('#parent_country_code').val('+965');
        $('#parent_status').val('1').trigger('change.select2');
        $('#parent_nursery_id').trigger('change.select2');
        $('#passwordRequiredMark').removeClass('d-none');
        $('#passwordHint').addClass('d-none');
    }

    $('#parent_nursery_id').on('change', function () { loadBranches($(this).val()); });

    $('#parent_avatar').on('change', function () {
        if (this.files[0]) setAvatarPreview(URL.createObjectURL(this.files[0]));
    });

    $('#togglePassword').on('click', function () {
        const $input = $('#parent_password');
        const show = $input.attr('type') === 'password';
        $input.attr('type', show ? 'text' : 'password');
        $(this).find('i').toggleClass('bx-hide', !show).toggleClass('bx-show', show);
    });

    $('#parent_mobile').on('input', function () { this.value = this.value.replace(/[^0-9]/g, ''); });

    // ---------- Add ----------
    $('#btnAddParent').on('click', function () {
        resetForm();
        $('#parentOffcanvasTitle, #btnSaveParentText').text(t.addNew);
        const $nursery = $('#parent_nursery_id');
        if ($nursery.find('option[value!=""]').length === 1) {
            $nursery.val($nursery.find('option[value!=""]').val()).trigger('change.select2');
        }
        loadBranches($nursery.val());
        offcanvas.show();
    });

    // ---------- Edit ----------
    $(document).on('click', '.btn-edit-parent', function () {
        $.get(`${baseUrl}/${$(this).data('id')}`, function (res) {
            if (!res.success) return;
            const d = res.data;
            resetForm();
            $('#parent_id').val(d.id);
            $('#parent_name').val(d.name);
            $('#parent_email').val(d.email);
            const $cc = $('#parent_country_code');
            if (!$cc.find(`option[value="${d.country_code}"]`).length) $cc.append(new Option(d.country_code, d.country_code));
            $cc.val(d.country_code);
            $('#parent_mobile').val(d.mobile);
            $('#parent_status').val(String(d.status)).trigger('change.select2');
            $('#parent_nursery_id').val(d.nursery_id || '').trigger('change.select2');
            loadBranches(d.nursery_id, d.branch_id);
            setAvatarPreview(d.avatar_url);
            $('#passwordRequiredMark').addClass('d-none');
            $('#passwordHint').removeClass('d-none');
            $('#parentOffcanvasTitle').text(t.edit);
            $('#btnSaveParentText').text(t.save);
            offcanvas.show();
        });
    });

    // ---------- Save ----------
    $('#parentForm').on('submit', function (e) {
        e.preventDefault();
        clearErrors();
        const id = $('#parent_id').val();
        const url = id ? `${baseUrl}/${id}/update` : baseUrl;
        const $btn = $('#btnSaveParent').prop('disabled', true);

        $.ajax({
            url, type: 'POST', data: new FormData(this), processData: false, contentType: false,
            success: function (res) {
                offcanvas.hide();
                Swal.fire({ icon: 'success', title: t.success, text: res.message, timer: 1600, showConfirmButton: false });
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    Object.entries(xhr.responseJSON.errors).forEach(([field, messages]) => {
                        $(`#parentForm [name="${field}"]`).addClass('is-invalid');
                        $(`#parentForm [data-error="${field}"]`).text(messages[0]);
                    });
                } else {
                    Swal.fire({ icon: 'error', title: t.error, text: xhr.responseJSON?.message || t.failed });
                }
            },
            complete: () => $btn.prop('disabled', false)
        });
    });

    // ---------- Toggle status ----------
    $(document).on('click', '.btn-toggle-parent-status', function () {
        $.ajax({
            url: `${baseUrl}/${$(this).data('id')}/toggle-status`, type: 'PATCH',
            success: res => { Swal.fire({ icon: 'success', title: t.success, text: res.message, timer: 1400, showConfirmButton: false }); table.ajax.reload(null, false); },
            error: xhr => Swal.fire({ icon: 'error', title: t.error, text: xhr.responseJSON?.message || t.failed })
        });
    });

    // ---------- Delete ----------
    $(document).on('click', '.btn-delete-parent', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: t.confirmDelete, icon: 'warning', showCancelButton: true,
            confirmButtonColor: '#ea5455', confirmButtonText: t.yesDelete, cancelButtonText: t.cancel
        }).then(result => {
            if (!result.isConfirmed) return;
            $.ajax({
                url: `${baseUrl}/${id}`, type: 'DELETE',
                success: res => { Swal.fire({ icon: 'success', title: t.deleted, text: res.message, timer: 1600, showConfirmButton: false }); table.ajax.reload(null, false); },
                error: xhr => Swal.fire({ icon: 'error', title: t.error, text: xhr.responseJSON?.message || t.failed })
            });
        });
    });
});
</script>
@endsection
