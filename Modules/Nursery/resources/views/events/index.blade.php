@extends('layouts/contentNavbarLayout')

@section('title', __('Events') . ' - ' . config('variables.templateName'))

@section('content')
<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ url('/') }}" class="text-muted fw-medium small">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);" class="text-muted fw-medium small">{{ __('Student Affairs') }}</a></li>
                <li class="breadcrumb-item active text-primary fw-medium small">{{ __('Events') }}</li>
            </ol>
        </nav>
        <h4 class="fw-bold mb-0 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-calendar-event text-primary font-24"></i>
            <span>{{ __('Events') }}</span>
            <span class="badge bg-label-primary rounded-pill fs-6" id="totalEventsCount">0</span>
        </h4>
    </div>
    <div class="d-flex gap-2">
        <button type="button" id="btnExportEvents" class="btn btn-label-secondary d-flex align-items-center gap-2">
            <i class="icon-base bx bx-export font-18"></i><span>{{ __('Export') }}</span>
        </button>
        @can('academic.events.create')
        <button type="button" id="btnAddEvent" class="btn btn-primary d-flex align-items-center gap-2 shadow-sm">
            <i class="icon-base bx bx-plus font-18"></i><span>{{ __('Add New Event') }}</span>
        </button>
        @endcan
    </div>
</div>

@if ($eventTypes->isEmpty())
    <div class="alert alert-warning">{{ __('No active event types found.') }}</div>
@endif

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
            <div class="col-6 col-lg-3">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_date_from">{{ __('From') }}</label>
                <input type="date" id="filter_date_from" class="form-control">
            </div>
            <div class="col-6 col-lg-3">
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
        <table id="eventsTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th class="text-center" style="width: 55px;">#</th>
                    <th>{{ __('Event Name') }}</th>
                    <th class="text-center">{{ __('Event Type') }}</th>
                    <th class="text-center">{{ __('Price') }}</th>
                    <th class="text-center">{{ __('Approved / Students') }}</th>
                    <th class="text-center">{{ __('Classes') }}</th>
                    <th class="text-center">{{ __('Branches') }}</th>
                    <th class="text-center">{{ __('Nursery') }}</th>
                    <th class="text-center">{{ __('From') }}</th>
                    <th class="text-center">{{ __('To') }}</th>
                    <th class="text-center">{{ __('Status') }}</th>
                    <th class="text-center" style="width: 100px;">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<!-- Add / Edit Offcanvas -->
<div class="offcanvas {{ app()->getLocale() === 'ar' ? 'offcanvas-start' : 'offcanvas-end' }} shadow-lg" tabindex="-1" id="eventOffcanvas" style="width: 460px; max-width: 95vw;">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title fw-bold" id="eventOffcanvasTitle">{{ __('Add New') }}</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body">
        <form id="eventForm" enctype="multipart/form-data" novalidate>
            <input type="hidden" id="event_id">

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="ev_attachment">{{ __('Add New Image, PDF') }}</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="icon-base bx bx-camera"></i></span>
                    <input type="file" name="attachment" id="ev_attachment" class="form-control" accept="image/*,.pdf">
                </div>
                <div class="small mt-1 d-none" id="ev_current_attachment">
                    <a href="#" target="_blank" id="ev_attachment_link"><i class="icon-base bx bx-paperclip"></i> {{ __('View current file') }}</a>
                    <label class="ms-2"><input type="checkbox" class="form-check-input" name="remove_attachment" value="1"> {{ __('Remove') }}</label>
                </div>
                <div class="invalid-feedback d-block" data-error="attachment"></div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="ev_nursery_id">{{ __('Nursery') }} <span class="text-danger">*</span></label>
                <select name="nursery_id" id="ev_nursery_id" class="form-select select2" data-allow-clear="false" data-placeholder="{{ __('Select Nursery') }}">
                    <option value="">{{ __('Select Nursery') }}</option>
                    @foreach ($nurseries as $n)<option value="{{ $n->id }}">{{ $n->name }}</option>@endforeach
                </select>
                <div class="invalid-feedback d-block" data-error="nursery_id"></div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="ev_branch_ids">{{ __('Branches') }}</label>
                <select name="branch_ids[]" id="ev_branch_ids" class="form-select select2" multiple data-placeholder="{{ __('All Branches') }}"></select>
                <div class="invalid-feedback d-block" data-error="branch_ids"></div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="ev_classroom_ids">{{ __('Classes') }}</label>
                <select name="classroom_ids[]" id="ev_classroom_ids" class="form-select select2" multiple data-placeholder="{{ __('All') }}"></select>
                <div class="invalid-feedback d-block" data-error="classroom_ids"></div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="ev_event_type_id">{{ __('Event Type') }} <span class="text-danger">*</span></label>
                <select name="event_type_id" id="ev_event_type_id" class="form-select select2" data-allow-clear="false" data-placeholder="{{ __('Select') }}">
                    <option value="">{{ __('Select') }}</option>
                    @foreach ($eventTypes as $type)<option value="{{ $type->id }}">{{ $type->name ?? '#' . $type->id }}</option>@endforeach
                </select>
                <div class="invalid-feedback d-block" data-error="event_type_id"></div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="ev_title_en">{{ __('Event Name') }} [English] <span class="text-danger">*</span></label>
                <input type="text" name="title_en" id="ev_title_en" class="form-control" dir="ltr" maxlength="191">
                <div class="invalid-feedback" data-error="title_en"></div>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="ev_title_ar">{{ __('Event Name') }} [Arabic] <span class="text-danger">*</span></label>
                <input type="text" name="title_ar" id="ev_title_ar" class="form-control" dir="rtl" maxlength="191">
                <div class="invalid-feedback" data-error="title_ar"></div>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="ev_body_en">{{ __('Event Details') }} [English]</label>
                <textarea name="body_en" id="ev_body_en" rows="4" class="form-control" dir="ltr"></textarea>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="ev_body_ar">{{ __('Event Details') }} [Arabic]</label>
                <textarea name="body_ar" id="ev_body_ar" rows="4" class="form-control" dir="rtl"></textarea>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-6">
                    <label class="form-label fw-semibold text-heading" for="ev_from">{{ __('From') }} <span class="text-danger">*</span></label>
                    <input type="date" name="from" id="ev_from" class="form-control">
                    <div class="invalid-feedback" data-error="from"></div>
                </div>
                <div class="col-6">
                    <label class="form-label fw-semibold text-heading" for="ev_to">{{ __('To') }} <span class="text-danger">*</span></label>
                    <input type="date" name="to" id="ev_to" class="form-control">
                    <div class="invalid-feedback" data-error="to"></div>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading" for="ev_price">{{ __('Price') }}</label>
                <input type="number" step="0.001" min="0" name="price" id="ev_price" class="form-control" dir="ltr">
                <div class="invalid-feedback" data-error="price"></div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-semibold text-heading" for="ev_status">{{ __('Status') }}</label>
                <select name="status" id="ev_status" class="form-select select2" data-allow-clear="false">
                    <option value="1">{{ __('Active') }}</option>
                    <option value="0">{{ __('Inactive') }}</option>
                </select>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary d-flex align-items-center gap-2" id="btnSaveEvent">
                    <i class="icon-base bx bx-check-square"></i><span id="btnSaveEventText">{{ __('Add New') }}</span>
                </button>
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="offcanvas">{{ __('Cancel') }}</button>
            </div>
        </form>
    </div>
</div>

<!-- Registered Students Modal -->
<div class="modal fade" id="eventStudentsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold"><span>{{ __('Registered Students') }}</span> — <span id="eventStudentsTitle"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th>#</th><th>{{ __('Student Name') }}</th><th>{{ __('Parent') }}</th><th class="text-center">{{ __('Payment') }}</th><th class="text-center">{{ __('Approval') }}</th></tr></thead>
                    <tbody id="eventStudentsBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    const baseUrl = @json(url('academic/events'));
    const offcanvasEl = document.getElementById('eventOffcanvas');
    const offcanvas = bootstrap.Offcanvas.getOrCreateInstance(offcanvasEl);
    const studentsModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('eventStudentsModal'));
    const canEdit = @json(auth()->user()->can('academic.events.edit'));
    const sources = {
        branches: @json($branches->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'nursery_id' => $b->nursery_id])->values()),
        classrooms: @json($classrooms),
    };
    const t = {
        addNew: @json(__('Add New')), edit: @json(__('Edit Event')), save: @json(__('Save Changes')),
        success: @json(__('Success')), error: @json(__('Error')), deleted: @json(__('Deleted')),
        confirmDelete: @json(__('Delete this event?')), yesDelete: @json(__('Yes, Delete')), cancel: @json(__('Cancel')),
        failed: @json(__('Something went wrong.')), paid: @json(__('Paid')), unpaid: @json(__('Unpaid')),
        empty: @json(__('No students registered yet.')),
    };

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });


    const filters = () => ({
        nursery_id: $('#filter_nursery_id').val() || '',
        status: $('#filter_status').val() ?? '',
        date_from: $('#filter_date_from').val(),
        date_to: $('#filter_date_to').val(),
    });

    const center = 'text-center align-middle';
    const table = $('#eventsTable').DataTable({
        processing: true,
        serverSide: true,
        pageLength: 25,
        dom: '<"row mx-2 py-3"<"col-sm-12 col-md-6 d-flex align-items-center justify-content-center justify-content-md-start"l><"col-sm-12 col-md-6 d-flex align-items-center justify-content-center justify-content-md-end"f>>t<"row mx-2 py-3"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>',
        language: { search: '', searchPlaceholder: "{{ __('Search') }}...", lengthMenu: '_MENU_' },
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        ajax: { url: @json(route('academic.events.data')), data: d => Object.assign(d, filters()) },
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, className: center,
              render: (data, type, row, meta) => `<strong class="text-muted">#${data || (meta.row + 1)}</strong>` },
            { data: 'title_formatted', name: 'title', className: 'align-middle' },
            { data: 'type_badge', name: 'type_name', className: center },
            { data: 'price_formatted', name: 'events.price', className: center },
            { data: 'students_formatted', name: 'students_count', className: center },
            { data: 'classrooms_formatted', name: 'classrooms', orderable: false, className: center },
            { data: 'branches_formatted', name: 'branches', orderable: false, className: center },
            { data: 'nursery_badge', name: 'events.nursery_id', orderable: false, className: center },
            { data: 'from_formatted', name: 'events.from', className: center },
            { data: 'to_formatted', name: 'events.to', className: center },
            { data: 'status_badge', name: 'events.status', className: center },
            { data: 'actions', name: 'actions', orderable: false, className: center },
        ].map(c => Object.assign({ searchable: false }, c)),
        order: [[8, 'desc']],
        drawCallback: function (settings) {
            if (settings.json && typeof settings.json.recordsFiltered !== 'undefined') {
                $('#totalEventsCount').text(settings.json.recordsFiltered);
            }
        }
    });

    $('#filter_nursery_id, #filter_status, #filter_date_from, #filter_date_to').on('change', () => table.ajax.reload());
    $('#btnResetFilters').on('click', () => {
        $('#filter_date_from, #filter_date_to').val('');
        $('#filter_nursery_id, #filter_status').val('').trigger('change.select2');
        table.search('').ajax.reload();
    });
    $('#btnExportEvents').on('click', () => { window.location = `${baseUrl}/export?${new URLSearchParams(filters())}`; });

    // ---------- Form ----------
    // Branches belong to a nursery; classrooms.nursery_id actually holds the branch id.
    function fillMulti(id, rows, selected = []) {
        const sel = (selected || []).map(String);
        const $el = $(id).empty();
        rows.forEach(r => $el.append(new Option(r.name || ('#' + r.id), r.id, false, sel.includes(String(r.id)))));
        $el.trigger('change.select2');
    }
    function fillClassrooms(selected = []) {
        const branchIds = ($('#ev_branch_ids').val() || []).map(String);
        const visible = $('#ev_branch_ids option').map((i, o) => String(o.value)).get();
        const scope = branchIds.length ? branchIds : visible;
        fillMulti('#ev_classroom_ids', sources.classrooms.filter(r => scope.includes(String(r.nursery_id))), selected);
    }
    function fillDependents(nurseryId, d = {}) {
        fillMulti('#ev_branch_ids', sources.branches.filter(r => !nurseryId || String(r.nursery_id) === String(nurseryId)), d.branch_ids);
        fillClassrooms(d.classroom_ids);
    }
    $('#ev_nursery_id').on('change', function () { fillDependents(this.value); });
    $('#ev_branch_ids').on('change', function () { fillClassrooms($('#ev_classroom_ids').val() || []); });

    function clearErrors() {
        $('#eventForm .is-invalid').removeClass('is-invalid');
        $('#eventForm [data-error]').text('');
    }
    function resetForm() {
        document.getElementById('eventForm').reset();
        clearErrors();
        $('#event_id').val('');
        $('#ev_current_attachment').addClass('d-none');
        $('#eventForm select.select2').val(null);
        $('#ev_status').val('1');
        $('#eventForm select.select2').trigger('change.select2');
    }

    $('#btnAddEvent').on('click', function () {
        resetForm();
        $('#eventOffcanvasTitle, #btnSaveEventText').text(t.addNew);
        const $n = $('#ev_nursery_id');
        const only = $n.find('option[value!=""]');
        if (only.length === 1) $n.val(only.val()).trigger('change.select2');
        fillDependents($n.val());
        offcanvas.show();
    });

    $(document).on('click', '.btn-edit-event', function () {
        $.get(`${baseUrl}/${$(this).data('id')}`, function (res) {
            const d = res.data;
            resetForm();
            $('#event_id').val(d.id);
            $('#ev_nursery_id').val(d.nursery_id).trigger('change.select2');
            fillDependents(d.nursery_id, d);
            $('#ev_event_type_id').val(d.event_type_id).trigger('change.select2');
            ['title_en', 'title_ar', 'body_en', 'body_ar', 'from', 'to', 'price'].forEach(f => $(`#ev_${f}`).val(d[f] ?? ''));
            $('#ev_status').val(String(d.status)).trigger('change.select2');
            if (d.attachment_url) {
                $('#ev_attachment_link').attr('href', d.attachment_url);
                $('#ev_current_attachment').removeClass('d-none');
            }
            $('#eventOffcanvasTitle').text(t.edit);
            $('#btnSaveEventText').text(t.save);
            offcanvas.show();
        });
    });

    $('#eventForm').on('submit', function (e) {
        e.preventDefault();
        clearErrors();
        const id = $('#event_id').val();
        const $btn = $('#btnSaveEvent').prop('disabled', true);
        $.ajax({ url: id ? `${baseUrl}/${id}/update` : baseUrl, type: 'POST', data: new FormData(this), processData: false, contentType: false })
            .done(res => {
                offcanvas.hide();
                Swal.fire({ icon: 'success', title: t.success, text: res.message, timer: 1500, showConfirmButton: false });
                table.ajax.reload(null, false);
            })
            .fail(xhr => {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    Object.entries(xhr.responseJSON.errors).forEach(([f, m]) => {
                        const key = f.split('.')[0];
                        $(`#eventForm [name="${key}"], #eventForm [name="${key}[]"]`).addClass('is-invalid');
                        $(`#eventForm [data-error="${key}"]`).text(m[0]);
                    });
                } else {
                    Swal.fire({ icon: 'error', title: t.error, text: xhr.responseJSON?.message || t.failed });
                }
            })
            .always(() => $btn.prop('disabled', false));
    });

    // ---------- Status / delete ----------
    $(document).on('click', '.btn-toggle-event', function () {
        $.ajax({ url: `${baseUrl}/${$(this).data('id')}/toggle-status`, type: 'PATCH' })
            .done(() => table.ajax.reload(null, false))
            .fail(xhr => Swal.fire({ icon: 'error', title: t.error, text: xhr.responseJSON?.message || t.failed }));
    });

    $(document).on('click', '.btn-delete-event', function () {
        const id = $(this).data('id');
        Swal.fire({ title: t.confirmDelete, icon: 'warning', showCancelButton: true, confirmButtonColor: '#ea5455', confirmButtonText: t.yesDelete, cancelButtonText: t.cancel })
            .then(r => {
                if (!r.isConfirmed) return;
                $.ajax({ url: `${baseUrl}/${id}`, type: 'DELETE' })
                    .done(res => { Swal.fire({ icon: 'success', title: t.deleted, text: res.message, timer: 1500, showConfirmButton: false }); table.ajax.reload(null, false); })
                    .fail(xhr => Swal.fire({ icon: 'error', title: t.error, text: xhr.responseJSON?.message || t.failed }));
            });
    });

    // ---------- Registered students ----------
    let currentEventId = null;
    function loadStudents() {
        $('#eventStudentsBody').html('<tr><td colspan="5" class="text-center py-4"><span class="spinner-border spinner-border-sm"></span></td></tr>');
        $.get(`${baseUrl}/${currentEventId}/students`, function (res) {
            const rows = res.data || [];
            $('#eventStudentsBody').html(rows.length ? rows.map((r, i) => `
                <tr>
                    <td class="text-muted">${i + 1}</td>
                    <td>${$('<div>').text(r.student_name || ('#' + r.student_id)).html()}</td>
                    <td>${$('<div>').text(r.parent_name || '-').html()}</td>
                    <td class="text-center">${Number(r.is_paid) ? `<span class="badge bg-label-success">${t.paid}</span>` : `<span class="badge bg-label-secondary">${t.unpaid}</span>`}</td>
                    <td class="text-center">
                        <div class="form-check form-switch d-inline-block mb-0">
                            <input class="form-check-input event-approve" type="checkbox" data-id="${r.id}" ${Number(r.approved) ? 'checked' : ''} ${canEdit ? '' : 'disabled'}>
                        </div>
                    </td>
                </tr>`).join('') : `<tr><td colspan="5" class="text-center text-muted py-4">${t.empty}</td></tr>`);
        });
    }
    $(document).on('click', '.btn-event-students', function () {
        currentEventId = $(this).data('id');
        $('#eventStudentsTitle').text($(this).data('title'));
        studentsModal.show();
        loadStudents();
    });
    $(document).on('change', '.event-approve', function () {
        $.ajax({ url: `${baseUrl}/${currentEventId}/students/${$(this).data('id')}/approve`, type: 'PATCH', data: { approved: this.checked ? 1 : 0 } })
            .done(() => table.ajax.reload(null, false))
            .fail(xhr => Swal.fire({ icon: 'error', title: t.error, text: xhr.responseJSON?.message || t.failed }));
    });
});
</script>
@endsection
