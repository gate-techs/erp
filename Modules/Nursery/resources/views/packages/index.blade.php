@extends('layouts/contentNavbarLayout')

@section('title', __('Packages') . ' - ' . config('variables.templateName'))

@section('content')
<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ url('/') }}" class="text-muted fw-medium small">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);" class="text-muted fw-medium small">{{ __('Fees & Packages') }}</a></li>
                <li class="breadcrumb-item active text-primary fw-medium small">{{ __('Packages') }}</li>
            </ol>
        </nav>
        <h4 class="fw-bold mb-0 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-package text-primary font-24"></i>
            <span>{{ __('Packages') }}</span>
            <span class="badge bg-label-primary rounded-pill fs-6" id="totalPackagesCount">{{ $totalCount }}</span>
        </h4>
    </div>

    @can('nursery.packages.create')
    <div>
        <a href="{{ route('packages.create') }}" class="btn btn-primary d-flex align-items-center gap-2 shadow-sm">
            <i class="icon-base bx bx-plus font-18"></i>
            <span>{{ __('Add Package') }}</span>
        </a>
    </div>
    @endcan
</div>

<!-- Filters Card -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body py-3">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-sm-6 col-lg-4">
                <label class="form-label fw-semibold text-heading small mb-1" for="filter_nursery_id">{{ __('Nursery') }}</label>
                <select id="filter_nursery_id" class="form-select select2" data-placeholder="{{ __('All Nurseries') }}" data-allow-clear="true">
                    <option value="">{{ __('All Nurseries') }}</option>
                    @foreach ($nurseries as $nursery)
                        <option value="{{ $nursery->id }}">{{ $nursery->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-sm-6 col-lg-3">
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
        <table id="packagesTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th class="text-center" style="width: 55px;">#</th>
                    <th>{{ __('Package Name') }}</th>
                    <th class="text-center">{{ __('Nursery') }}</th>
                    <th class="text-center">{{ __('Price') }}</th>
                    <th class="text-center">{{ __('Discount Value') }}</th>
                    <th class="text-center">{{ __('Total After Discount') }}</th>
                    <th class="text-center">{{ __('Date') }}</th>
                    <th class="text-center">{{ __('Status') }}</th>
                    <th class="text-center" style="width: 120px;">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<!-- View Package Modal -->
<div class="modal fade" id="packageViewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="viewPackageTitle">{{ __('Package Details') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4" id="viewPackageBody"></div>
        </div>
    </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    const dataUrl = @json(route('packages.data'));
    const baseUrl = @json(url('packages'));
    const viewModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('packageViewModal'));

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
    });

    const esc = value => $('<div>').text(value ?? '').html();

    const table = $('#packagesTable').DataTable({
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
            { data: 'title_formatted', name: 'id', orderable: false, className: 'align-middle' },
            { data: 'nursery_badge', name: 'nursery_id', orderable: false, className: 'text-center align-middle' },
            { data: 'price_formatted', name: 'price', className: 'text-center align-middle' },
            { data: 'discount_formatted', name: 'discount', className: 'text-center align-middle' },
            { data: 'total_price_formatted', name: 'total_price', className: 'text-center align-middle' },
            { data: 'date_formatted', name: 'created_at', className: 'text-center align-middle' },
            { data: 'status_badge', name: 'status', className: 'text-center align-middle' },
            { data: 'actions', name: 'actions', orderable: false, searchable: false, className: 'text-center align-middle' }
        ],
        order: [[6, 'desc']],
        drawCallback: function (settings) {
            if (settings.json && typeof settings.json.recordsFiltered !== 'undefined') {
                $('#totalPackagesCount').text(settings.json.recordsFiltered);
            }
        }
    });

    $('#filter_nursery_id, #filter_status').on('change', () => table.ajax.reload());
    $('#btnResetFilters').on('click', () => {
        $('#filter_nursery_id, #filter_status').val('').trigger('change.select2');
        table.search('').ajax.reload();
    });

    $(document).on('click', '.btn-toggle-package-status', function () {
        $.ajax({
            url: `${baseUrl}/${$(this).data('id')}/toggle-status`,
            type: 'PATCH',
            success: function (res) {
                Swal.fire({ icon: 'success', title: "{{ __('Success') }}", text: res.message, timer: 1600, showConfirmButton: false });
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                Swal.fire({ icon: 'error', title: "{{ __('Error') }}", text: xhr.responseJSON?.message || "{{ __('Unable to update status.') }}" });
            }
        });
    });

    $(document).on('click', '.btn-delete-package', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: "{{ __('Delete this package?') }}",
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
                    Swal.fire({ icon: 'success', title: "{{ __('Deleted') }}", text: res.message, timer: 1600, showConfirmButton: false });
                    table.ajax.reload(null, false);
                },
                error: function (xhr) {
                    Swal.fire({ icon: 'error', title: "{{ __('Error') }}", text: xhr.responseJSON?.message || "{{ __('Failed to delete record.') }}" });
                }
            });
        });
    });

    $(document).on('click', '.btn-view-package', function () {
        $.get(`${baseUrl}/${$(this).data('id')}`, function (res) {
            if (!res.success) return;
            const d = res.data;
            $('#viewPackageTitle').text(d.title_ar || d.title_en);
            const featuresHtml = (d.features || []).length
                ? `<ul class="mb-0">${d.features.map(f => `<li>${esc(f)}</li>`).join('')}</ul>`
                : '<span class="text-muted">-</span>';
            const videosHtml = (d.videos || []).length
                ? `<ul class="mb-0">${d.videos.map(v => `<li><a href="${esc(v)}" target="_blank">${esc(v)}</a></li>`).join('')}</ul>`
                : '<span class="text-muted">-</span>';

            $('#viewPackageBody').html(`
                <div class="row g-3">
                    <div class="col-md-6"><strong>{{ __('Package Name [Arabic]') }}:</strong><div>${esc(d.title_ar)}</div></div>
                    <div class="col-md-6"><strong>{{ __('Package Name [English]') }}:</strong><div dir="ltr">${esc(d.title_en)}</div></div>
                    <div class="col-md-4"><strong>{{ __('Price') }}:</strong> <span>${esc(d.price)}</span></div>
                    <div class="col-md-4"><strong>{{ __('Discount Value') }}:</strong> <span class="text-danger">${esc(d.discount)}</span></div>
                    <div class="col-md-4"><strong>{{ __('Total After Discount') }}:</strong> <span class="badge bg-label-success">${esc(d.total_price)}</span></div>
                    <div class="col-12"><strong>{{ __('Features') }}:</strong>${featuresHtml}</div>
                    <div class="col-12"><strong>{{ __('Videos') }}:</strong>${videosHtml}</div>
                </div>
            `);
            viewModal.show();
        });
    });

    @if (session('success'))
        Swal.fire({ icon: 'success', title: "{{ __('Success') }}", text: @json(session('success')), timer: 2000, showConfirmButton: false });
    @endif
});
</script>
@endsection
