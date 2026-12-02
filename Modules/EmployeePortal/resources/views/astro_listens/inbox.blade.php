@extends('employeeportal::layouts.master')

@section('title', __('Receive Astro Listens Messages'))

@section('content')
<div class="loans-history-page-container">
    <div class="loans-nav-header">
        <a href="{{ route('portal.dashboard') }}" class="loans-back-btn" title="{{ __('Back') }}">
            <i class="bx {{ app()->getLocale() === 'ar' ? 'bx-right-arrow-alt' : 'bx-left-arrow-alt' }}"></i>
        </a>
        <h1 class="loans-header-title">{{ __('Receive Astro Listens Messages') }}</h1>
        <span class="loans-back-btn" style="visibility: hidden;"></span>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 rounded-3 mb-3 py-2 px-3 small d-flex align-items-center gap-2">
            <i class="bx bx-check-circle fs-5"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    <!-- Status Filter Tabs -->
    <div class="loans-tabs-scroller mb-3">
        <a href="{{ route('portal.astro-listens.inbox', ['status' => 'all']) }}"
           class="loans-tab-item {{ $statusFilter === 'all' ? 'active' : '' }}">
            <span>{{ __('All') }}</span>
            <span class="tab-count">{{ $counts['all'] }}</span>
        </a>
        <a href="{{ route('portal.astro-listens.inbox', ['status' => 'pending']) }}"
           class="loans-tab-item {{ $statusFilter === 'pending' ? 'active' : '' }}">
            <span>{{ __('Pending') }}</span>
            <span class="tab-count">{{ $counts['pending'] }}</span>
        </a>
        <a href="{{ route('portal.astro-listens.inbox', ['status' => 'replied']) }}"
           class="loans-tab-item {{ $statusFilter === 'replied' ? 'active' : '' }}">
            <span>{{ __('Replied') }}</span>
            <span class="tab-count">{{ $counts['replied'] }}</span>
        </a>
    </div>

    @forelse($messages as $msg)
        <div class="card border-0 shadow-sm mb-3" style="border-radius: 16px;">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                    <div>
                        <div class="fw-bold text-dark">{{ $msg->subject }}</div>
                        <small class="text-muted">
                            {{ $msg->employee?->employee_code ?? '' }} - {{ $msg->employee?->name ?? '-' }}
                        </small>
                    </div>
                    @if($msg->status === 'replied')
                        <span class="badge bg-label-success rounded-pill">{{ __('Replied') }}</span>
                    @else
                        <span class="badge bg-label-warning rounded-pill">{{ __('Pending') }}</span>
                    @endif
                </div>

                <p class="text-secondary small mb-2 mt-2">{{ $msg->message }}</p>

                <div class="text-muted mb-3" style="font-size: 0.75rem;">
                    <i class="bx bx-time-five me-1"></i>{{ $msg->created_at->format('Y-m-d H:i') }}
                </div>

                <form method="POST" action="{{ route('portal.astro-listens.reply', $msg->id) }}">
                    @csrf
                    <div class="mb-2">
                        <textarea name="admin_reply" rows="2" class="form-control form-control-sm" style="border-radius: 10px;" required maxlength="3000" placeholder="{{ __('Write your reply to the employee...') }}">{{ $msg->admin_reply }}</textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm w-100" style="border-radius: 10px;">
                        <i class="bx bx-send me-1"></i> {{ $msg->admin_reply ? __('Update Reply') : __('Send Reply') }}
                    </button>
                </form>
            </div>
        </div>
    @empty
        <div class="card border-0 shadow-sm" style="border-radius: 16px;">
            <div class="card-body text-center py-5 text-muted">
                <i class="bx bx-message-rounded-dots fs-1 mb-2 d-block opacity-50"></i>
                <div class="small">{{ __('No messages found.') }}</div>
            </div>
        </div>
    @endforelse
</div>
@endsection
