@extends('layouts/contentNavbarLayout')

@section('title', __('Student Withdrawal Requests') . ' - ' . config('variables.templateName'))

@section('content')
<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ url('/') }}" class="text-muted fw-medium small">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);" class="text-muted fw-medium small">{{ __('Student Affairs') }}</a></li>
                <li class="breadcrumb-item active text-primary fw-medium small">{{ __('Student Withdrawal Requests') }}</li>
            </ol>
        </nav>
        <h4 class="fw-bold mb-0 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-log-out-circle text-primary font-24"></i>
            <span>{{ __('Student Withdrawal Requests') }}</span>
            <span class="badge bg-label-primary rounded-pill fs-6" id="totalWithdrawalsCount">{{ $totalCount }}</span>
        </h4>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="{{ route('academic.withdrawal-requests.export') }}" id="btnExportCsv" class="btn btn-outline-secondary d-flex align-items-center gap-2">
            <i class="icon-base bx bx-export font-18"></i>
            <span>{{ __('تصدير') }}</span>
        </a>
        @can('academic.withdrawal-requests.create')
            <a href="{{ route('academic.withdrawal-requests.create') }}" class="btn btn-primary d-flex align-items-center gap-2 shadow-sm">
                <i class="icon-base bx bx-plus font-18"></i>
                <span>{{ __('Add Withdrawal Request') }}</span>
            </a>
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
                        <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_date">{{ __('Date') }}</label>
                <input type="date" id="filter_date" class="form-control js-flatpickr-date">
            </div>

            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_status">{{ __('Status') }}</label>
                <select id="filter_status" class="form-select select2" data-placeholder="{{ __('All Statuses') }}" data-allow-clear="true">
                    <option value="">{{ __('All Statuses') }}</option>
                    <option value="pending">{{ __('Pending') }}</option>
                    <option value="completed">{{ __('Completed') }}</option>
                    <option value="rejected">{{ __('Rejected') }}</option>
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
        <table id="withdrawalRequestsTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th class="text-center" style="width: 55px;">#</th>
                    <th>{{ __('Nursery') }}</th>
                    <th>{{ __('Branch') }}</th>
                    <th>{{ __('Student Name') }}</th>
                    <th>{{ __('Civil ID') }}</th>
                    <th>{{ __('Classroom') }}</th>
                    <th>{{ __('Parent Name') }}</th>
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
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    const dataUrl = "{{ route('academic.withdrawal-requests.data') }}";
    const exportBaseUrl = "{{ route('academic.withdrawal-requests.export') }}";
    const deleteBaseUrl = "{{ url('academic/withdrawal-requests') }}";

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
    });

    const table = $('#withdrawalRequestsTable').DataTable({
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
                d.nursery_id = $('#filter_nursery_id').val();
                d.branch_id  = $('#filter_branch_id').val();
                d.date       = $('#filter_date').val();
                d.status     = $('#filter_status').val();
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
            { data: 'nursery_badge', name: 'nursery_id', orderable: false, className: 'align-middle' },
            { data: 'branch_badge', name: 'branch_id', orderable: false, className: 'align-middle' },
            { data: 'student_name', name: 'student_id', orderable: false, className: 'align-middle' },
            { data: 'civil_id_formatted', name: 'civil_id', className: 'align-middle' },
            { data: 'classroom_name', name: 'classroom_id', orderable: false, className: 'align-middle' },
            { data: 'parent_name', name: 'parent_id', orderable: false, className: 'align-middle' },
            { data: 'date_formatted', name: 'date', className: 'text-center align-middle' },
            { data: 'status_badge', name: 'manager_signature', className: 'text-center align-middle', orderable: false },
            { data: 'created_by_name', name: 'created_by', orderable: false, className: 'align-middle' },
            { data: 'actions', name: 'actions', orderable: false, searchable: false, className: 'text-center align-middle' }
        ],
        order: [[7, 'desc']],
        drawCallback: function (settings) {
            if (settings.json && typeof settings.json.recordsFiltered !== 'undefined') {
                $('#totalWithdrawalsCount').text(settings.json.recordsFiltered);
            }
        }
    });

    function syncExportUrl() {
        const params = new URLSearchParams();
        if ($('#filter_nursery_id').val()) params.set('nursery_id', $('#filter_nursery_id').val());
        if ($('#filter_branch_id').val()) params.set('branch_id', $('#filter_branch_id').val());
        if ($('#filter_date').val()) params.set('date', $('#filter_date').val());
        if ($('#filter_status').val()) params.set('status', $('#filter_status').val());
        if (table.search()) params.set('search_text', table.search());
        const qs = params.toString();
        $('#btnExportCsv').attr('href', qs ? `${exportBaseUrl}?${qs}` : exportBaseUrl);
    }

    $('#filter_nursery_id, #filter_branch_id, #filter_date, #filter_status').on('change', function () {
        syncExportUrl();
        table.ajax.reload();
    });

    table.on('search.dt', syncExportUrl);

    $('#btnResetFilters').on('click', function () {
        $('#filter_nursery_id').val('').trigger('change.select2');
        $('#filter_branch_id').val('').trigger('change.select2');
        $('#filter_status').val('').trigger('change.select2');
        const dateEl = document.getElementById('filter_date');
        if (dateEl && dateEl._flatpickr) {
            dateEl._flatpickr.clear();
        } else {
            $('#filter_date').val('');
        }
        table.search('');
        syncExportUrl();
        table.ajax.reload();
    });

    // Delete action
    $(document).on('click', '.btn-delete-withdrawal', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: "{{ __('Delete this withdrawal request?') }}",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ea5455',
            confirmButtonText: "{{ __('Yes, Delete') }}",
            cancelButtonText: "{{ __('Cancel') }}"
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: `${deleteBaseUrl}/${id}`,
                    type: 'DELETE',
                    success: function (res) {
                        Swal.fire({
                            icon: 'success',
                            title: "{{ __('Deleted') }}",
                            text: res.message,
                            timer: 1800,
                            showConfirmButton: false
                        });
                        table.ajax.reload(null, false);
                    },
                    error: function (xhr) {
                        Swal.fire({
                            icon: 'error',
                            title: "{{ __('Error') }}",
                            text: xhr.responseJSON?.message || "{{ __('Failed to delete record.') }}"
                        });
                    }
                });
            }
        });
    });

    @if (session('success'))
        Swal.fire({
            icon: 'success',
            title: "{{ __('Success') }}",
            text: @json(session('success')),
            timer: 2200,
            showConfirmButton: false
        });
    @endif
});
</script>
@endsection
