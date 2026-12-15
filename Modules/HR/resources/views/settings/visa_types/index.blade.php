@extends('layouts/contentNavbarLayout')

@section('title', __('Visa Types') . ' - ' . config('variables.templateName'))

@section('content')
<!-- Header -->
<div class="mb-4">
    <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
        <i class="icon-base bx bx-slider-alt text-primary font-22"></i>
        {{ __('HR Settings') }}
    </h4>
</div>

<!-- 2-Column Layout with Sub-Sidebar -->
<div class="row g-4">
    <!-- Sub-Sidebar Column -->
    <div class="col-12 col-md-4 col-lg-3">
        @include('hr::settings.partials.sidebar')
    </div>

    <!-- Main Content Column -->
    <div class="col-12 col-md-8 col-lg-9">
        <!-- Action Bar: Title & Add Button -->
        <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-3">
            <div>
                <h5 class="fw-bold mb-1 d-flex align-items-center gap-2 text-heading">
                    <i class="icon-base bx bx-id-card text-primary"></i>
                    {{ __('Visa Types') }}
                </h5>
                <p class="text-muted mb-0 small">{{ __('Manage employee visa and residency types (e.g., Article 18, Article 22, Visit).') }}</p>
            </div>

            <div>
                <button type="button" class="btn btn-primary d-flex align-items-center justify-content-center gap-2 shadow-sm w-100 w-sm-auto" data-bs-toggle="offcanvas" data-bs-target="#offcanvasAddVisaType" aria-controls="offcanvasAddVisaType">
                    <i class="icon-base bx bx-plus font-18"></i>
                    <span>{{ __('Add New Visa Type') }}</span>
                </button>
            </div>
        </div>

        <!-- Visa Types Server-Side DataTable Card -->
        <div class="card shadow-sm border-0">
            <div class="card-datatable">
                <table id="visaTypesTable" class="table table-hover border-top w-100 text-nowrap">
                    <thead>
                        <tr>
                            <th style="width: 60px;">#</th>
                            <th>{{ __('Arabic Name') }}</th>
                            <th>{{ __('English Name') }}</th>
                            <th>{{ __('Parent Category') }}</th>
                            <th>{{ __('Description') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Created Date') }}</th>
                            <th class="text-center" style="width: 120px;">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Loaded via DataTables Server-Side -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- 1. Offcanvas: Add New Visa Type                                           -->
<!-- ========================================================================= -->
<div class="offcanvas {{ app()->getLocale() === 'ar' ? 'offcanvas-start' : 'offcanvas-end' }} shadow-lg" tabindex="-1" id="offcanvasAddVisaType" aria-labelledby="offcanvasAddVisaTypeLabel" style="width: 480px; max-width: 95vw;">
    <div class="offcanvas-header border-bottom py-3 px-4">
        <h5 id="offcanvasAddVisaTypeLabel" class="offcanvas-title fw-bold text-heading d-flex align-items-center gap-2 mb-0">
            <i class="icon-base bx bx-plus text-primary"></i>
            <span>{{ __('Add New Visa Type') }}</span>
        </h5>
        <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>

    <div class="offcanvas-body p-4">
        <form action="{{ route('hr.settings.visa-types.store') }}" method="POST" id="addVisaTypeForm">
            @csrf
            <input type="hidden" name="type" value="visa-types">

            <!-- Parent Category (Optional) -->
            <div class="mb-3">
                <label class="form-label fw-semibold">{{ __('Parent Category') }} <small class="text-muted">({{ __('Optional') }})</small></label>
                <select class="form-select select2" name="parent_id" id="add_parent_id" data-placeholder="{{ __('Select Parent Category') }}" data-allow-clear="true">
                    <option value="">{{ __('None (Main Category)') }}</option>
                    @foreach ($parents as $parent)
                        <option value="{{ $parent->id }}">{{ $parent->name }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Arabic Name -->
            <div class="mb-3">
                <label class="form-label required fw-semibold">{{ __('Visa Type Name [Arabic]') }} <span class="text-danger">*</span></label>
                <input type="text" name="name_ar" class="form-control" placeholder="{{ __('e.g. إقامة عمل مادة 18 / التحاق بعائل مادة 22') }}" required dir="rtl">
            </div>

            <!-- English Name -->
            <div class="mb-3">
                <label class="form-label required fw-semibold">{{ __('Visa Type Name [English]') }} <span class="text-danger">*</span></label>
                <input type="text" name="name_en" class="form-control" placeholder="{{ __('e.g. Work Visa (Article 18) / Family Visa (Article 22)') }}" required dir="ltr">
            </div>

            <!-- Arabic Description -->
            <div class="mb-3">
                <label class="form-label fw-semibold">{{ __('Description [Arabic]') }}</label>
                <textarea name="description_ar" class="form-control" rows="2" placeholder="{{ __('Optional description...') }}" dir="rtl"></textarea>
            </div>

            <!-- English Description -->
            <div class="mb-3">
                <label class="form-label fw-semibold">{{ __('Description [English]') }}</label>
                <textarea name="description_en" class="form-control" rows="2" placeholder="{{ __('Optional description...') }}" dir="ltr"></textarea>
            </div>

            <!-- Status -->
            <div class="mb-4">
                <label class="form-label required fw-semibold">{{ __('Status') }} <span class="text-danger">*</span></label>
                <select class="form-select select2" name="status" id="add_status" data-placeholder="{{ __('Select Status') }}" required>
                    @foreach ($statuses as $statusCase)
                        <option value="{{ $statusCase->value }}" {{ $statusCase->value === 'active' ? 'selected' : '' }}>
                            {{ $statusCase->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Form Actions -->
            <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="offcanvas">{{ __('Cancel') }}</button>
                <button type="submit" class="btn btn-primary d-flex align-items-center gap-1">
                    <i class="icon-base bx bx-check"></i>
                    <span>{{ __('Save') }}</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================================================= -->
<!-- 2. Offcanvas: Edit Visa Type                                              -->
<!-- ========================================================================= -->
<div class="offcanvas {{ app()->getLocale() === 'ar' ? 'offcanvas-start' : 'offcanvas-end' }} shadow-lg" tabindex="-1" id="offcanvasEditVisaType" aria-labelledby="offcanvasEditVisaTypeLabel" style="width: 480px; max-width: 95vw;">
    <div class="offcanvas-header border-bottom py-3 px-4">
        <h5 id="offcanvasEditVisaTypeLabel" class="offcanvas-title fw-bold text-heading d-flex align-items-center gap-2 mb-0">
            <i class="icon-base bx bx-edit text-warning"></i>
            <span>{{ __('Edit Visa Type') }}</span>
        </h5>
        <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>

    <div class="offcanvas-body p-4">
        <form action="" method="POST" id="editVisaTypeForm">
            @csrf
            @method('PUT')
            <input type="hidden" name="type" value="visa-types">

            <!-- Hidden ID -->
            <input type="hidden" id="edit_id" name="id">

            <!-- Parent Category (Optional) -->
            <div class="mb-3">
                <label class="form-label fw-semibold">{{ __('Parent Category') }} <small class="text-muted">({{ __('Optional') }})</small></label>
                <select class="form-select select2" name="parent_id" id="edit_parent_id" data-placeholder="{{ __('Select Parent Category') }}" data-allow-clear="true">
                    <option value="">{{ __('None (Main Category)') }}</option>
                    @foreach ($parents as $parent)
                        <option value="{{ $parent->id }}">{{ $parent->name }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Arabic Name -->
            <div class="mb-3">
                <label class="form-label required fw-semibold">{{ __('Visa Type Name [Arabic]') }} <span class="text-danger">*</span></label>
                <input type="text" name="name_ar" id="edit_name_ar" class="form-control" required dir="rtl">
            </div>

            <!-- English Name -->
            <div class="mb-3">
                <label class="form-label required fw-semibold">{{ __('Visa Type Name [English]') }} <span class="text-danger">*</span></label>
                <input type="text" name="name_en" id="edit_name_en" class="form-control" required dir="ltr">
            </div>

            <!-- Arabic Description -->
            <div class="mb-3">
                <label class="form-label fw-semibold">{{ __('Description [Arabic]') }}</label>
                <textarea name="description_ar" id="edit_description_ar" class="form-control" rows="2" dir="rtl"></textarea>
            </div>

            <!-- English Description -->
            <div class="mb-3">
                <label class="form-label fw-semibold">{{ __('Description [English]') }}</label>
                <textarea name="description_en" id="edit_description_en" class="form-control" rows="2" dir="ltr"></textarea>
            </div>

            <!-- Status -->
            <div class="mb-4">
                <label class="form-label required fw-semibold">{{ __('Status') }} <span class="text-danger">*</span></label>
                <select class="form-select select2" name="status" id="edit_status" data-placeholder="{{ __('Select Status') }}" required>
                    @foreach ($statuses as $statusCase)
                        <option value="{{ $statusCase->value }}">{{ $statusCase->label() }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Form Actions -->
            <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="offcanvas">{{ __('Cancel') }}</button>
                <button type="submit" class="btn btn-primary d-flex align-items-center gap-1">
                    <i class="icon-base bx bx-check"></i>
                    <span>{{ __('Save Changes') }}</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================================================= -->
<!-- 3. Modal: Delete Confirmation                                             -->
<!-- ========================================================================= -->
<div class="modal fade" id="deleteConfirmModal" tabindex="-1" aria-labelledby="deleteConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="" method="POST" id="deleteVisaTypeForm" class="modal-content border-0 shadow">
            @csrf
            @method('DELETE')
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title text-danger fw-bold d-flex align-items-center gap-2" id="deleteConfirmModalLabel">
                    <i class="icon-base bx bx-trash font-20"></i>
                    {{ __('Delete Visa Type') }}
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <div class="avatar avatar-lg bg-label-danger mx-auto mb-3">
                    <i class="icon-base bx bx-error-circle fs-2"></i>
                </div>
                <h5 class="mb-2 fw-semibold">{{ __('Are you sure you want to delete this visa type?') }}</h5>
                <p class="text-muted mb-0">
                    <span id="deleteItemName" class="fw-bold text-heading"></span>
                </p>
                <p class="text-muted small mt-1">{{ __('This action will remove this visa type and unlink any dependent sub-categories.') }}</p>
            </div>
            <div class="modal-footer border-top justify-content-center gap-2">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="submit" class="btn btn-danger">{{ __('Yes, Delete') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('page-script')
<script>
window.addEventListener('load', function () {
    const $ = window.jQuery || window.$;
    if (!$ || !$.fn.DataTable) {
        console.error('jQuery or DataTables not loaded');
        return;
    }

    const dataUrl = "{{ route('hr.settings.visa-types.data') }}";
    const baseUrl = "{{ url('hr/settings/visa-types') }}";

    const table = $('#visaTypesTable').DataTable({
        processing: true,
        serverSide: true,
        pagingType: 'simple_numbers',
        ajax: dataUrl,
        columns: [
            {
                data: 'DT_RowIndex',
                name: 'DT_RowIndex',
                orderable: false,
                searchable: false,
                render: (data, type, row, meta) => `<strong class="text-muted">#${data || (meta.row + 1 + (meta.settings._iDisplayStart || 0))}</strong>`
            },
            {
                data: 'name_ar',
                name: 'name_ar',
                render: data => `<span class="fw-semibold text-heading">${data || '-'}</span>`
            },
            {
                data: 'name_en',
                name: 'name_en',
                render: data => `<span class="text-body">${data || '-'}</span>`
            },
            {
                data: 'parent_name',
                name: 'parent_id',
                render: data => `<span class="badge bg-label-info">${data || '-'}</span>`
            },
            {
                data: 'description_ar',
                name: 'description_ar',
                render: (data, type, row) => `<span class="text-muted small">${data || row.description_en || '-'}</span>`
            },
            {
                data: 'status',
                name: 'status'
            },
            {
                data: 'created_at',
                name: 'created_at',
                render: data => `<small class="text-muted">${data || '-'}</small>`
            },
            {
                data: null,
                orderable: false,
                searchable: false,
                className: 'text-center',
                render: (data, type, row) => {
                    const rowJson = encodeURIComponent(JSON.stringify(row));
                    return `
                        <div class="d-inline-flex gap-1">
                            <button type="button" class="btn btn-icon btn-sm btn-outline-primary edit-visa-btn" data-row="${rowJson}" title="{{ __('Edit') }}">
                                <i class="icon-base bx bx-edit-alt"></i>
                            </button>
                            <button type="button" class="btn btn-icon btn-sm btn-outline-danger delete-visa-btn" data-id="${row.id}" data-name="${row.name_ar || row.name_en}" title="{{ __('Delete') }}">
                                <i class="icon-base bx bx-trash"></i>
                            </button>
                        </div>
                    `;
                }
            }
        ],
        order: [[0, 'asc']]
    });

    const editOffcanvasEl = document.getElementById('offcanvasEditVisaType');
    const editForm = document.getElementById('editVisaTypeForm');

    $(document).on('click', '.edit-visa-btn', function () {
        const row = JSON.parse(decodeURIComponent($(this).data('row')));

        editForm.action = baseUrl + '/' + row.id;
        $('#edit_id').val(row.id);
        $('#edit_name_ar').val(row.name_ar || '');
        $('#edit_name_en').val(row.name_en || '');
        $('#edit_description_ar').val(row.description_ar || '');
        $('#edit_description_en').val(row.description_en || '');
        $('#edit_status').val(row.status_raw || row.status).trigger('change');
        $('#edit_parent_id').val(row.parent_id || '').trigger('change');

        $('#edit_parent_id option').prop('disabled', false);
        $('#edit_parent_id option[value="' + row.id + '"]').prop('disabled', true);
        $('#edit_parent_id').trigger('change');

        if (editOffcanvasEl) {
            const editOffcanvas = bootstrap.Offcanvas.getOrCreateInstance(editOffcanvasEl);
            editOffcanvas.show();
        }
    });

    function setupSelect2(container = document) {
        if (typeof window.initSelect2 === 'function') {
            window.initSelect2(container);
        } else if ($.fn.select2) {
            $(container).find('.select2').each(function () {
                if (!$(this).hasClass('select2-hidden-accessible')) {
                    $(this).select2({
                        placeholder: $(this).data('placeholder') || '',
                        allowClear: $(this).data('allow-clear') !== false,
                        width: '100%',
                        dropdownParent: $(this).closest('.offcanvas').length ? $(this).closest('.offcanvas') : $(document.body)
                    });
                }
            });
        }
    }

    setupSelect2();

    $(document).on('shown.bs.offcanvas', function (e) {
        setupSelect2(e.target);
    });

    const deleteModalEl = document.getElementById('deleteConfirmModal');
    const deleteModal = deleteModalEl ? new bootstrap.Modal(deleteModalEl) : null;
    const deleteForm = document.getElementById('deleteVisaTypeForm');
    const deleteTargetName = document.getElementById('deleteItemName');

    $(document).on('click', '.delete-visa-btn', function () {
        const id = $(this).data('id');
        const name = $(this).data('name');

        deleteForm.action = baseUrl + '/' + id;
        deleteTargetName.textContent = name || '';

        if (deleteModal) {
            deleteModal.show();
        }
    });
});
</script>
@endsection
