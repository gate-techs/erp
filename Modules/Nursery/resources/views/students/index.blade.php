@extends('layouts/contentNavbarLayout')

@section('title', __('Students') . ' - ' . config('variables.templateName'))

@section('content')
<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ url('/') }}" class="text-muted fw-medium small">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);" class="text-muted fw-medium small">{{ __('Student Affairs') }}</a></li>
                <li class="breadcrumb-item active text-primary fw-medium small">{{ __('Students') }}</li>
            </ol>
        </nav>
        <h4 class="fw-bold mb-0 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-face text-primary font-24"></i>
            <span>{{ __('Students') }}</span>
            <span class="badge bg-label-primary rounded-pill fs-6" id="totalStudentsCount">{{ $totalCount }}</span>
        </h4>
    </div>
    <div>
        <button type="button" id="btnExportStudents" class="btn btn-label-secondary d-flex align-items-center gap-2">
            <i class="icon-base bx bx-export font-18"></i><span>{{ __('Export') }}</span>
        </button>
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
                    @foreach ($nurseries as $n)<option value="{{ $n->id }}">{{ $n->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_parent_id">{{ __('Parents') }}</label>
                <select id="filter_parent_id" class="form-select select2" data-placeholder="{{ __('All Parents') }}" data-allow-clear="true">
                    <option value="">{{ __('All Parents') }}</option>
                    @foreach ($parents as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_status">{{ __('Status') }}</label>
                <select id="filter_status" class="form-select select2" data-placeholder="{{ __('All Statuses') }}" data-allow-clear="true">
                    <option value="">{{ __('All Statuses') }}</option>
                    <option value="1">{{ __('Enrollment Approved') }}</option>
                    <option value="2">{{ __('Under Review') }}</option>
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_disease">{{ __('Disease') }}</label>
                <select id="filter_disease" class="form-select select2" data-placeholder="{{ __('All') }}" data-allow-clear="true">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($diseases as $key => $label)<option value="{{ $key }}">{{ __($label) }}</option>@endforeach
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
        <table id="studentsTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th class="text-center" style="width: 55px;">#</th>
                    <th>{{ __('Student Name') }}</th>
                    <th>{{ __('Parent') }}</th>
                    <th class="text-center">{{ __('Educational Stage') }}</th>
                    <th class="text-center">{{ __('Class') }}</th>
                    <th class="text-center">{{ __('Semester') }}</th>
                    <th class="text-center">{{ __('Branch') }}</th>
                    <th class="text-center">{{ __('Nursery') }}</th>
                    <th class="text-center">{{ __('Date') }}</th>
                    <th class="text-center">{{ __('Status') }}</th>
                    <th class="text-center">{{ __('Documents Upload') }}</th>
                    <th class="text-center">{{ __('Added By') }}</th>
                    <th class="text-center">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<!-- Partial Edit Offcanvas -->
<div class="offcanvas {{ app()->getLocale() === 'ar' ? 'offcanvas-start' : 'offcanvas-end' }} shadow-lg" tabindex="-1" id="studentOffcanvas" style="width: 440px; max-width: 95vw;">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title fw-bold">{{ __('Partial Edit') }}</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body">
        <form id="studentForm" novalidate>
            <input type="hidden" id="student_id">
            @php
                $field = function ($name, $label, $required = false) {
                    return '<label class="form-label fw-semibold text-heading" for="st_' . $name . '">' . e($label) . ($required ? ' <span class="text-danger">*</span>' : '') . '</label>';
                };
            @endphp
            <div class="mb-3">{!! $field('student_name_ar', __('Student Name') . ' [' . __('Arabic') . ']', true) !!}
                <input type="text" name="student_name_ar" id="st_student_name_ar" class="form-control" dir="rtl" maxlength="191">
                <div class="invalid-feedback" data-error="student_name_ar"></div></div>
            <div class="mb-3">{!! $field('student_name_en', __('Student Name') . ' [' . __('English') . ']') !!}
                <input type="text" name="student_name_en" id="st_student_name_en" class="form-control" dir="ltr" maxlength="191">
                <div class="invalid-feedback" data-error="student_name_en"></div></div>
            <div class="mb-3">{!! $field('nursery_id', __('Nursery'), true) !!}
                <select name="nursery_id" id="st_nursery_id" class="form-select">
                    <option value="">{{ __('Select Nursery') }}</option>
                    @foreach ($nurseries as $n)<option value="{{ $n->id }}">{{ $n->name }}</option>@endforeach
                </select><div class="invalid-feedback" data-error="nursery_id"></div></div>
            <div class="mb-3">{!! $field('branch_id', __('Branch'), true) !!}
                <select name="branch_id" id="st_branch_id" class="form-select" data-source="branches"></select>
                <div class="invalid-feedback" data-error="branch_id"></div></div>
            <div class="mb-3">{!! $field('parent_id', __('Parent'), true) !!}
                <select name="parent_id" id="st_parent_id" class="form-select" data-source="parents"></select>
                <div class="invalid-feedback" data-error="parent_id"></div></div>
            <div class="mb-3">{!! $field('stage_id', __('Educational Stage')) !!}
                <select name="stage_id" id="st_stage_id" class="form-select" data-source="stages"></select></div>
            <div class="mb-3">{!! $field('classroom_id', __('Class')) !!}
                <select name="classroom_id" id="st_classroom_id" class="form-select" data-source="classrooms"></select></div>
            <div class="mb-3">{!! $field('semester_id', __('Semester')) !!}
                <select name="semester_id" id="st_semester_id" class="form-select" data-source="semesters"></select></div>
            <div class="mb-4">{!! $field('status', __('Status')) !!}
                <select name="status" id="st_status" class="form-select">
                    <option value="1">{{ __('Enrollment Approved') }}</option>
                    <option value="2">{{ __('Under Review') }}</option>
                </select></div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary d-flex align-items-center gap-2" id="btnSaveStudent">
                    <i class="icon-base bx bx-check-square"></i><span>{{ __('Save Changes') }}</span>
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
    const baseUrl = @json(url('academic/students'));
    const offcanvas = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('studentOffcanvas'));
    const sources = {
        branches: @json($branches->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'nursery_id' => $b->nursery_id])->values()),
        parents: @json($parents),
        stages: @json($stages),
        classrooms: @json($classrooms),
        semesters: @json($semesters),
    };
    const t = {
        select: @json(__('Select')), success: @json(__('Success')), error: @json(__('Error')),
        deleted: @json(__('Deleted')), confirmDelete: @json(__('Delete this student?')),
        yesDelete: @json(__('Yes, Delete')), cancel: @json(__('Cancel')), failed: @json(__('Something went wrong.')),
    };

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

    const currentFilters = () => ({
        nursery_id: $('#filter_nursery_id').val() || '',
        parent_id: $('#filter_parent_id').val() || '',
        status: $('#filter_status').val() || '',
        disease: $('#filter_disease').val() || '',
    });

    const center = 'text-center align-middle';
    const table = $('#studentsTable').DataTable({
        processing: true,
        serverSide: true,
        pageLength: 25,
        dom: '<"row mx-2 py-3"<"col-sm-12 col-md-6 d-flex align-items-center justify-content-center justify-content-md-start"l><"col-sm-12 col-md-6 d-flex align-items-center justify-content-center justify-content-md-end"f>>t<"row mx-2 py-3"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>',
        language: { search: '', searchPlaceholder: "{{ __('Search') }}...", lengthMenu: '_MENU_' },
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        ajax: { url: @json(route('academic.students.data')), data: d => Object.assign(d, currentFilters()) },
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false, className: center,
              render: (data, type, row, meta) => `<strong class="text-muted">#${data || (meta.row + 1)}</strong>` },
            { data: 'name_formatted', name: 'student_name', className: 'align-middle' },
            { data: 'parent', name: 'parent_name', className: 'align-middle' },
            { data: 'stage_badge', name: 'stage_name', className: center },
            { data: 'classroom_badge', name: 'classroom_name', className: center },
            { data: 'semester_badge', name: 'semester_name', className: center },
            { data: 'branch_badge', name: 'students.branch_id', orderable: false, className: center },
            { data: 'nursery_badge', name: 'students.nursery_id', orderable: false, className: center },
            { data: 'date_formatted', name: 'students.created_at', className: center },
            { data: 'status_badge', name: 'students.status', className: center },
            { data: 'documents_badge', name: 'documents_percent', className: center },
            { data: 'creator', name: 'creator_name', orderable: false, className: center },
            { data: 'actions', name: 'actions', orderable: false, searchable: false, className: center },
        ].map(c => Object.assign({ searchable: false }, c)),
        order: [[8, 'desc']],
        drawCallback: function (settings) {
            if (settings.json && typeof settings.json.recordsFiltered !== 'undefined') {
                $('#totalStudentsCount').text(settings.json.recordsFiltered);
            }
            document.querySelectorAll('#studentsTable [data-bs-toggle="tooltip"]').forEach(el => bootstrap.Tooltip.getOrCreateInstance(el));
        }
    });

    $('#filter_nursery_id, #filter_parent_id, #filter_status, #filter_disease').on('change', () => table.ajax.reload());
    $('#btnResetFilters').on('click', () => {
        $('#filter_nursery_id, #filter_parent_id, #filter_status, #filter_disease').val('').trigger('change.select2');
        table.search('').ajax.reload();
    });
    $('#btnExportStudents').on('click', () => {
        window.location = `${baseUrl}/export?${new URLSearchParams(currentFilters()).toString()}`;
    });

    // ---------- Attendance ----------
    $(document).on('change', '.attendance-radio', function () {
        $.post(`${baseUrl}/${$(this).data('id')}/attendance`, { status: this.value })
            .done(res => Swal.fire({ icon: 'success', title: res.message, toast: true, position: 'top', timer: 1300, showConfirmButton: false }))
            .fail(xhr => Swal.fire({ icon: 'error', title: t.error, text: xhr.responseJSON?.message || t.failed }));
    });

    // ---------- Partial edit ----------
    function fillSelect(name, selected, nurseryId) {
        const $sel = $(`#st_${name}`).empty().append(`<option value="">${t.select}</option>`);
        sources[$sel.data('source')]
            .filter(r => !nurseryId || !r.nursery_id || String(r.nursery_id) === String(nurseryId))
            .forEach(r => $sel.append(new Option(r.name || ('#' + r.id), r.id, false, String(r.id) === String(selected ?? ''))));
    }
    function fillDependents(nurseryId, d = {}) {
        ['branch_id', 'parent_id', 'stage_id', 'classroom_id', 'semester_id'].forEach(f => fillSelect(f, d[f], nurseryId));
    }
    $('#st_nursery_id').on('change', function () {
        const keep = {};
        ['parent_id'].forEach(f => keep[f] = $(`#st_${f}`).val());
        fillDependents(this.value, keep);
    });

    window.openStudentQuickEdit = function (id) {
        $.get(`${baseUrl}/${id}`, function (res) {
            const d = res.data;
            $('#studentForm .is-invalid').removeClass('is-invalid');
            $('#studentForm [data-error]').text('');
            $('#student_id').val(d.id);
            $('#st_student_name_ar').val(d.student_name_ar);
            $('#st_student_name_en').val(d.student_name_en);
            $('#st_nursery_id').val(d.nursery_id || '');
            fillDependents(d.nursery_id, d);
            $('#st_status').val(String(d.status === 2 ? 2 : 1));
            offcanvas.show();
        });
    };

    $('#studentForm').on('submit', function (e) {
        e.preventDefault();
        $('#studentForm .is-invalid').removeClass('is-invalid');
        $('#studentForm [data-error]').text('');
        const $btn = $('#btnSaveStudent').prop('disabled', true);
        $.post(`${baseUrl}/${$('#student_id').val()}/quick-update`, $(this).serialize())
            .done(res => {
                offcanvas.hide();
                Swal.fire({ icon: 'success', title: t.success, text: res.message, timer: 1500, showConfirmButton: false });
                table.ajax.reload(null, false);
            })
            .fail(xhr => {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    Object.entries(xhr.responseJSON.errors).forEach(([f, m]) => {
                        $(`#studentForm [name="${f}"]`).addClass('is-invalid');
                        $(`#studentForm [data-error="${f}"]`).text(m[0]);
                    });
                } else {
                    Swal.fire({ icon: 'error', title: t.error, text: xhr.responseJSON?.message || t.failed });
                }
            })
            .always(() => $btn.prop('disabled', false));
    });

    // ---------- Delete ----------
    window.deleteStudent = function (id) {
        Swal.fire({ title: t.confirmDelete, icon: 'warning', showCancelButton: true, confirmButtonColor: '#ea5455',
            confirmButtonText: t.yesDelete, cancelButtonText: t.cancel })
            .then(r => {
                if (!r.isConfirmed) return;
                $.ajax({ url: `${baseUrl}/${id}`, type: 'DELETE' })
                    .done(res => { Swal.fire({ icon: 'success', title: t.deleted, text: res.message, timer: 1500, showConfirmButton: false }); table.ajax.reload(null, false); })
                    .fail(xhr => Swal.fire({ icon: 'error', title: t.error, text: xhr.responseJSON?.message || t.failed }));
            });
    };
});
</script>
@endsection
