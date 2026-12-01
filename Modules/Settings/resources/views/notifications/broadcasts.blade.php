@extends('layouts/contentNavbarLayout')
@section('title', __('General Notifications'))
@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4"><div><h4 class="fw-bold mb-1"><i class="bx bx-broadcast text-primary me-2"></i>{{ __('General Notifications') }}</h4><p class="text-muted mb-0">{{ __('Manage messages sent to users.') }}</p></div><a href="{{ route('notifications.broadcasts.create') }}" class="btn btn-primary d-inline-flex align-items-center justify-content-center gap-2 shadow-sm"><i class="icon-base bx bx-plus font-18"></i><span>{{ __('New General Notification') }}</span></a></div>
<div class="card border-0 shadow-sm"><div class="card-body"><div class="card-datatable table-responsive"><table id="broadcastsTable" class="table table-hover align-middle border-top w-100 text-nowrap"><thead><tr><th>{{ __('Message') }}</th><th>{{ __('Audience') }}</th><th>{{ __('Recipients') }}</th><th>{{ __('Status') }}</th><th>{{ __('Scheduled At') }}</th><th>{{ __('Created At') }}</th><th>{{ __('Actions') }}</th></tr></thead></table></div></div></div>

<div class="modal fade" id="broadcastViewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="broadcastModalTitle">{{ __('Notification Details') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <small class="text-muted d-block">{{ __('Title (Arabic)') }}</small>
                    <strong id="bmTitleAr">-</strong>
                </div>
                <div class="mb-3">
                    <small class="text-muted d-block">{{ __('Title (English)') }}</small>
                    <strong id="bmTitleEn">-</strong>
                </div>
                <div class="mb-3">
                    <small class="text-muted d-block">{{ __('Message (Arabic)') }}</small>
                    <p class="mb-0" id="bmMsgAr" style="white-space: pre-wrap;">-</p>
                </div>
                <div class="mb-3">
                    <small class="text-muted d-block">{{ __('Message (English)') }}</small>
                    <p class="mb-0" id="bmMsgEn" style="white-space: pre-wrap;">-</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const resendUrlTemplate = '{{ route('notifications.broadcasts.resend', ['batch' => '__ID__']) }}';
    const csrfToken = '{{ csrf_token() }}';

    const table = $('#broadcastsTable').DataTable({ processing: true, serverSide: true, ajax: '{{ route('notifications.broadcasts.data') }}', order: [[5, 'desc']], columns: [
        { data: 'title', name: 'title', render: data => `<strong>${data}</strong>` },
        { data: 'audience', name: 'audience' },
        { data: 'recipients', name: 'recipients' },
        { data: 'status', name: 'status' },
        { data: 'scheduled_at', name: 'scheduled_at' },
        { data: 'created_at', name: 'created_at' },
        { data: null, orderable: false, searchable: false, render: function (data, type, row) {
            const resendUrl = resendUrlTemplate.replace('__ID__', row.id);
            return `<div class="d-flex align-items-center gap-1">
                <button type="button" class="btn btn-sm btn-outline-info view-broadcast-btn" title="{{ __('View') }}"><i class="bx bx-show"></i></button>
                <form method="POST" action="${resendUrl}" class="d-inline" onsubmit="return confirm('{{ __('Are you sure you want to resend this notification?') }}')">
                    <input type="hidden" name="_token" value="${csrfToken}">
                    <button type="submit" class="btn btn-sm btn-outline-primary" title="{{ __('Resend') }}"><i class="bx bx-refresh"></i></button>
                </form>
            </div>`;
        }}
    ], language: { search: '{{ __('Search:') }}', emptyTable: '{{ __('No general notifications have been sent yet.') }}', processing: '{{ __('Loading...') }}' } });

    $('#broadcastsTable tbody').on('click', '.view-broadcast-btn', function () {
        const row = table.row($(this).closest('tr')).data();
        const payload = row?.payload || {};
        $('#bmTitleAr').text(payload.title_ar || '-');
        $('#bmTitleEn').text(payload.title_en || '-');
        $('#bmMsgAr').text(payload.message_ar || '-');
        $('#bmMsgEn').text(payload.message_en || '-');
        new bootstrap.Modal(document.getElementById('broadcastViewModal')).show();
    });
});
</script>
@endsection
