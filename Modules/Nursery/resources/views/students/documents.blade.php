@extends('layouts/contentNavbarLayout')

@section('title', __('Student Attachments') . ' - ' . config('variables.templateName'))

@section('content')
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ url('/') }}" class="text-muted fw-medium small">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('academic.students.index') }}" class="text-muted fw-medium small">{{ __('Students') }}</a></li>
                <li class="breadcrumb-item active text-primary fw-medium small">{{ __('Student Attachments') }}</li>
            </ol>
        </nav>
        <h4 class="fw-bold mb-0 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-clipboard text-primary font-24"></i>
            <span>{{ __('Student Attachments') }}</span>
            <span class="text-muted fs-6 fw-normal">— {{ $student->student_name }}</span>
        </h4>
    </div>
    <a href="{{ route('academic.students.index') }}" class="btn btn-label-secondary">{{ __('Back') }}</a>
</div>

<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover border-top mb-0 text-nowrap">
            <thead>
                <tr>
                    <th style="width: 60px;">{{ __('ID') }}</th>
                    <th>{{ __('Name') }}</th>
                    <th class="text-center">{{ __('Date') }}</th>
                    <th class="text-center">{{ __('Expiry Date') }}</th>
                    <th class="text-center">{{ __('Status') }}</th>
                    <th>{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($documents as $i => $row)
                    @php($doc = $row['document'])
                    <tr>
                        <td class="text-muted">#{{ $i + 1 }}</td>
                        <td class="fw-medium text-heading">
                            {{ $row['type']->name }}
                            @if ($row['type']->is_required)<span class="text-danger">*</span>@endif
                        </td>
                        <td class="text-center">{{ $doc?->created_at?->format('Y-m-d') ?? '—' }}</td>
                        <td class="text-center">
                            @if ($doc?->expiry_date)
                                <span class="{{ $doc->expiry_date->isPast() ? 'text-danger fw-semibold' : '' }}">{{ $doc->expiry_date->format('Y-m-d') }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-center">
                            @if (! $doc)
                                <span class="badge bg-label-secondary">{{ __('Not Uploaded') }}</span>
                            @elseif ($doc->status === 'approved')
                                <span class="badge bg-label-success">{{ __('Approved') }}</span>
                            @elseif ($doc->status === 'rejected')
                                <span class="badge bg-label-danger" title="{{ $doc->rejection_reason }}">{{ __('Rejected') }}</span>
                            @else
                                <span class="badge bg-label-warning">{{ __('Pending') }}</span>
                            @endif
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                @if ($doc)
                                    <a href="{{ $doc->file_url }}" target="_blank" class="btn btn-sm rounded-pill btn-secondary">{{ __('View File') }}</a>
                                    @can('academic.students.edit')
                                        @if ($doc->status !== 'approved')
                                            <button type="button" class="btn btn-sm rounded-pill btn-success btn-review" data-id="{{ $doc->id }}" data-status="approved">{{ __('Approve') }}</button>
                                        @endif
                                        @if ($doc->status !== 'rejected')
                                            <button type="button" class="btn btn-sm rounded-pill btn-danger btn-review" data-id="{{ $doc->id }}" data-status="rejected">{{ __('Reject') }}</button>
                                        @endif
                                        <button type="button" class="btn btn-sm rounded-pill btn-primary btn-expiry" data-id="{{ $doc->id }}" data-value="{{ $doc->expiry_date?->format('Y-m-d') }}">
                                            <i class="icon-base bx bx-calendar me-1"></i>{{ __('Expiry Date') }}
                                        </button>
                                    @endcan
                                @endif
                                @can('academic.students.edit')
                                    <label class="btn btn-sm rounded-pill btn-label-primary mb-0">
                                        <i class="icon-base bx bx-upload me-1"></i>{{ $doc ? __('Replace') : __('Upload') }}
                                        <input type="file" class="d-none doc-upload" data-type="{{ $row['type']->id }}" accept=".pdf,image/*">
                                    </label>
                                    @if ($doc)
                                        <button type="button" class="btn btn-sm btn-icon btn-text-danger btn-delete-doc" data-id="{{ $doc->id }}" title="{{ __('Delete') }}"><i class="icon-base bx bx-trash"></i></button>
                                    @endif
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    const base = @json(url('academic/students/' . $student->id . '/documents'));
    const t = {
        error: @json(__('Error')), failed: @json(__('Something went wrong.')),
        reason: @json(__('Rejection reason (optional)')), reject: @json(__('Reject')), cancel: @json(__('Cancel')),
        expiry: @json(__('Expiry Date')), save: @json(__('Save')), confirmDelete: @json(__('Delete this file?')), yes: @json(__('Yes, Delete')),
    };
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

    const done = res => Swal.fire({ icon: 'success', title: res.message, timer: 1200, showConfirmButton: false }).then(() => location.reload());
    const fail = xhr => Swal.fire({ icon: 'error', title: t.error,
        text: xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors)[0][0] : (xhr.responseJSON?.message || t.failed) });

    $('.doc-upload').on('change', function () {
        if (!this.files[0]) return;
        const fd = new FormData();
        fd.append('document_type_id', $(this).data('type'));
        fd.append('file', this.files[0]);
        $.ajax({ url: base, type: 'POST', data: fd, processData: false, contentType: false }).done(done).fail(fail);
    });

    $('.btn-review').on('click', async function () {
        const id = $(this).data('id'), status = $(this).data('status');
        let reason = null;
        if (status === 'rejected') {
            const r = await Swal.fire({ title: t.reason, input: 'text', showCancelButton: true, confirmButtonText: t.reject, cancelButtonText: t.cancel, confirmButtonColor: '#ea5455' });
            if (!r.isConfirmed) return;
            reason = r.value;
        }
        $.ajax({ url: `${base}/${id}/review`, type: 'PATCH', data: { status, reason } }).done(done).fail(fail);
    });

    $('.btn-expiry').on('click', async function () {
        const id = $(this).data('id');
        const r = await Swal.fire({ title: t.expiry, input: 'date', inputValue: $(this).data('value') || '', showCancelButton: true, confirmButtonText: t.save, cancelButtonText: t.cancel });
        if (!r.isConfirmed) return;
        $.ajax({ url: `${base}/${id}/expiry`, type: 'PATCH', data: { expiry_date: r.value } }).done(done).fail(fail);
    });

    $('.btn-delete-doc').on('click', function () {
        const id = $(this).data('id');
        Swal.fire({ title: t.confirmDelete, icon: 'warning', showCancelButton: true, confirmButtonColor: '#ea5455', confirmButtonText: t.yes, cancelButtonText: t.cancel })
            .then(r => r.isConfirmed && $.ajax({ url: `${base}/${id}`, type: 'DELETE' }).done(done).fail(fail));
    });
});
</script>
@endsection
