@extends('layouts/contentNavbarLayout')

@section('title', __('Student Attendance Reports') . ' - ' . config('variables.templateName'))

@section('content')
<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ url('/') }}" class="text-muted fw-medium small">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);" class="text-muted fw-medium small">{{ __('Student Affairs') }}</a></li>
                <li class="breadcrumb-item active text-primary fw-medium small">{{ __('Student Attendance Reports') }}</li>
            </ol>
        </nav>
        <h4 class="fw-bold mb-0 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-calendar-check text-primary font-24"></i>
            <span>{{ __('Student Attendance Reports') }}</span>
            <span class="badge bg-label-primary rounded-pill fs-6" id="totalCount">0</span>
        </h4>
    </div>
    <div>
        <button type="button" id="btnExport" class="btn btn-label-secondary d-flex align-items-center gap-2">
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
            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_branch_id">{{ __('Branch') }}</label>
                <select id="filter_branch_id" class="form-select select2" data-placeholder="{{ __('All Branches') }}" data-allow-clear="true">
                    <option value="">{{ __('All Branches') }}</option>
                    @foreach ($branches as $b)<option value="{{ $b->id }}" data-nursery="{{ $b->nursery_id }}">{{ $b->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_classroom_id">{{ __('Class') }}</label>
                <select id="filter_classroom_id" class="form-select select2" data-placeholder="{{ __('All') }}" data-allow-clear="true">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($classrooms as $c)<option value="{{ $c->id }}" data-nursery="{{ $c->nursery_id }}">{{ $c->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_date_from">{{ __('From') }}</label>
                <input type="date" id="filter_date_from" class="form-control" value="{{ $defaultFrom }}">
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_date_to">{{ __('To') }}</label>
                <input type="date" id="filter_date_to" class="form-control" value="{{ $defaultTo }}">
            </div>
            <div class="col-12 col-lg-1">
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
        <table id="attendanceTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th class="text-center" style="width: 55px;">#</th>
                    <th>{{ __('Student Name') }}</th>
                    <th>{{ __('Civil ID') }}</th>
                    <th class="text-center">{{ __('Class') }}</th>
                    <th class="text-center">{{ __('Semester') }}</th>
                    <th class="text-center">{{ __('Branch') }}</th>
                    <th class="text-center">{{ __('Nursery') }}</th>
                    <th class="text-center">{{ __('Number of Days') }}</th>
                    <th class="text-center">{{ __('Present') }}</th>
                    <th class="text-center">{{ __('Absent') }}</th>
                    <th class="text-center">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<!-- History Modal -->
<div class="modal fade" id="historyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold"><span>{{ __('Attendance Log') }}</span> — <span id="historyName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Day') }}</th><th class="text-center">{{ __('Status') }}</th></tr></thead>
                    <tbody id="historyBody"></tbody>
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
    const baseUrl = @json(url('academic/attendance-report'));
    const defaults = { from: @json($defaultFrom), to: @json($defaultTo) };
    const historyModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('historyModal'));
    const t = { present: @json(__('Present')), absent: @json(__('Absent')), empty: @json(__('No records in this period.')) };

    const filters = () => ({
        nursery_id: $('#filter_nursery_id').val() || '',
        branch_id: $('#filter_branch_id').val() || '',
        classroom_id: $('#filter_classroom_id').val() || '',
        date_from: $('#filter_date_from').val(),
        date_to: $('#filter_date_to').val(),
    });

    const center = 'text-center align-middle';
    const table = $('#attendanceTable').DataTable({
        processing: true,
        serverSide: true,
        pageLength: 25,
        dom: '<"row mx-2 py-3"<"col-sm-12 col-md-6 d-flex align-items-center justify-content-center justify-content-md-start"l><"col-sm-12 col-md-6 d-flex align-items-center justify-content-center justify-content-md-end"f>>t<"row mx-2 py-3"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>',
        language: { search: '', searchPlaceholder: "{{ __('Search') }}...", lengthMenu: '_MENU_' },
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        ajax: { url: @json(route('academic.attendance-report.data')), data: d => Object.assign(d, filters()) },
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, className: center,
              render: (data, type, row, meta) => `<strong class="text-muted">#${data || (meta.row + 1)}</strong>` },
            { data: 'name_formatted', name: 'student_name', className: 'align-middle' },
            { data: 'civil', name: 'students.civil_id', className: 'align-middle' },
            { data: 'classroom_badge', name: 'classroom_name', className: center },
            { data: 'semester_badge', name: 'semester_name', className: center },
            { data: 'branch_badge', name: 'students.branch_id', orderable: false, className: center },
            { data: 'nursery_badge', name: 'students.nursery_id', orderable: false, className: center },
            { data: 'days_badge', name: 'days_count', className: center },
            { data: 'present_badge', name: 'present_count', className: center },
            { data: 'absent_badge', name: 'absent_count', className: center },
            { data: 'actions', name: 'actions', orderable: false, className: center },
        ].map(c => Object.assign({ searchable: false }, c)),
        order: [[0, 'asc']],
        drawCallback: function (settings) {
            if (settings.json && typeof settings.json.recordsFiltered !== 'undefined') {
                $('#totalCount').text(settings.json.recordsFiltered);
            }
        }
    });

    // Narrow branch/class lists to the chosen nursery.
    const original = { branch: $('#filter_branch_id option').clone(), classroom: $('#filter_classroom_id option').clone() };
    // classrooms.nursery_id actually holds the branch id, so classes follow the branch list.
    function filterClassrooms() {
        const branchId = $('#filter_branch_id').val();
        const branchIds = $('#filter_branch_id option').map((i, o) => o.value).get().filter(Boolean);
        $('#filter_classroom_id').empty().append(original.classroom.filter(function () {
            const owner = String($(this).data('nursery'));
            return !this.value || (branchId ? owner === String(branchId) : branchIds.includes(owner));
        }).clone()).val('').trigger('change.select2');
    }
    $('#filter_nursery_id').on('change', function () {
        const id = $(this).val();
        $('#filter_branch_id').empty().append(original.branch.filter(function () {
            return !this.value || !id || String($(this).data('nursery')) === String(id);
        }).clone()).val('').trigger('change.select2');
        filterClassrooms();
        table.ajax.reload();
    });
    $('#filter_branch_id').on('change', () => { filterClassrooms(); table.ajax.reload(); });
    $('#filter_classroom_id, #filter_date_from, #filter_date_to').on('change', () => table.ajax.reload());
    $('#btnResetFilters').on('click', () => {
        $('#filter_date_from').val(defaults.from);
        $('#filter_date_to').val(defaults.to);
        $('#filter_nursery_id').val('').trigger('change.select2').trigger('change');
        table.search('');
    });
    $('#btnExport').on('click', () => { window.location = `${baseUrl}/export?${new URLSearchParams(filters())}`; });

    $(document).on('click', '.btn-history', function () {
        $('#historyName').text($(this).data('name'));
        $('#historyBody').html('<tr><td colspan="3" class="text-center py-4"><span class="spinner-border spinner-border-sm"></span></td></tr>');
        historyModal.show();
        const f = filters();
        $.get(`${baseUrl}/${$(this).data('id')}/history`, { date_from: f.date_from, date_to: f.date_to }, function (res) {
            const rows = res.data || [];
            $('#historyBody').html(rows.length ? rows.map(r => `
                <tr>
                    <td>${r.date}</td>
                    <td>${r.day}</td>
                    <td class="text-center">${r.status === 1
                        ? `<span class="badge bg-label-success">${t.present}</span>`
                        : `<span class="badge bg-label-danger">${t.absent}</span>`}</td>
                </tr>`).join('') : `<tr><td colspan="3" class="text-center text-muted py-4">${t.empty}</td></tr>`);
        });
    });
});
</script>
@endsection
