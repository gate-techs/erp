@extends('layouts/contentNavbarLayout')

@section('title', __('Receive Astro Listens Messages'))

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <!-- Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h4 class="fw-bold py-1 mb-0">
                <span class="text-muted fw-light">{{ __('Human Resources') }} /</span>
                {{ __('Receive Astro Listens Messages') }}
            </h4>
        </div>
        <div class="btn-group">
            <a href="{{ route('hr.astro-listens.index') }}" class="btn btn-outline-primary {{ !request('status') ? 'active' : '' }}">{{ __('All') }}</a>
            <a href="{{ route('hr.astro-listens.index', ['status' => 'pending']) }}" class="btn btn-outline-warning {{ request('status') === 'pending' ? 'active' : '' }}">{{ __('Pending') }}</a>
            <a href="{{ route('hr.astro-listens.index', ['status' => 'replied']) }}" class="btn btn-outline-success {{ request('status') === 'replied' ? 'active' : '' }}">{{ __('Replied') }}</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bx bx-check-circle me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <!-- Messages Table Card -->
    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 50px;">#</th>
                        <th style="min-width: 200px;">{{ __('Employee') }}</th>
                        <th style="min-width: 280px;">{{ __('Subject') }} & {{ __('Message') }}</th>
                        <th style="min-width: 220px;">{{ __('Management Reply') }}</th>
                        <th class="text-center" style="width: 110px;">{{ __('Status') }}</th>
                        <th class="text-center" style="width: 130px;">{{ __('Date') }}</th>
                        <th class="text-center" style="width: 120px;">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($messages as $index => $msg)
                        <tr>
                            <td class="text-center text-muted small">{{ $messages->firstItem() + $index }}</td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="avatar avatar-sm bg-label-primary rounded-circle d-flex align-items-center justify-content-center">
                                        <span class="fw-bold small">{{ mb_substr($msg->employee?->name ?? 'U', 0, 1) }}</span>
                                    </div>
                                    <div>
                                        <div class="fw-semibold text-dark">{{ $msg->employee?->name ?? '-' }}</div>
                                        <small class="text-muted font-monospace">{{ $msg->employee?->employee_code ?? '' }}</small>
                                        @if($msg->employee?->department?->name)
                                            <small class="text-muted">• {{ $msg->employee->department->name }}</small>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="fw-bold text-dark mb-1">{{ $msg->subject }}</div>
                                <div class="text-muted small">{{ $msg->message }}</div>
                            </td>
                            <td>
                                @if($msg->admin_reply)
                                    <div class="text-dark small">{{ $msg->admin_reply }}</div>
                                    <small class="text-muted">
                                        {{ $msg->replier?->name ?? '' }}
                                        @if($msg->replied_at) • {{ $msg->replied_at->format('Y-m-d H:i') }} @endif
                                    </small>
                                @else
                                    <span class="text-muted small">-</span>
                                @endif
                            </td>
                            <td class="text-center">
                                @if($msg->status === 'replied')
                                    <span class="badge bg-label-success">{{ __('Replied') }}</span>
                                @else
                                    <span class="badge bg-label-warning">{{ __('Pending') }}</span>
                                @endif
                            </td>
                            <td class="text-center font-monospace small text-muted">
                                {{ $msg->created_at->format('Y-m-d') }}
                                <span class="d-block">{{ $msg->created_at->format('H:i') }}</span>
                            </td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#replyModal-{{ $msg->id }}">
                                    <i class="bx bx-reply me-1"></i> {{ $msg->admin_reply ? __('Update Reply') : __('Send Reply') }}
                                </button>
                            </td>
                        </tr>

                        <!-- Reply Modal -->
                        <div class="modal fade" id="replyModal-{{ $msg->id }}" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <form method="POST" action="{{ route('hr.astro-listens.reply', $msg->id) }}">
                                        @csrf
                                        <div class="modal-header">
                                            <h5 class="modal-title fw-bold">{{ $msg->subject }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="p-3 rounded bg-light mb-3 small text-dark">
                                                {{ $msg->message }}
                                            </div>
                                            <label class="form-label small fw-semibold">{{ __('Management Reply') }}</label>
                                            <textarea name="admin_reply" rows="4" class="form-control" required maxlength="3000" placeholder="{{ __('Write your reply to the employee...') }}">{{ $msg->admin_reply }}</textarea>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bx bx-send me-1"></i> {{ __('Send Reply') }}
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bx bx-message-rounded-dots fs-1 mb-2 d-block"></i>
                                {{ __('No messages found.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($messages->hasPages())
            <div class="card-footer bg-transparent border-top py-3">
                {{ $messages->links('pagination::app') }}
            </div>
        @endif
    </div>
</div>
@endsection
