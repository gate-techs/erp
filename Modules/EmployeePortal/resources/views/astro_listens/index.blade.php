@extends('employeeportal::layouts.master')

@section('title', __('Astro Listens'))

@section('content')
@php
    $statusFilter = request('status', 'all');
    $allCount     = $messages->count();
    $pendingCount = $messages->where('status', 'pending')->count();
    $repliedCount = $messages->where('status', 'replied')->count();
    $filteredMessages = match ($statusFilter) {
        'pending' => $messages->where('status', 'pending'),
        'replied' => $messages->where('status', 'replied'),
        default   => $messages,
    };
@endphp

<div class="loans-history-page-container">
    <!-- Top Navigation Header -->
    <div class="loans-nav-header">
        <a href="{{ route('portal.requests') }}" class="loans-back-btn" title="{{ __('Back') }}">
            <i class="bx {{ app()->getLocale() === 'ar' ? 'bx-right-arrow-alt' : 'bx-left-arrow-alt' }}"></i>
        </a>
        <h1 class="loans-header-title">{{ __('Astro Listens') }}</h1>
        <button type="button" class="loans-back-btn" data-bs-toggle="collapse" data-bs-target="#composeMessageBox" aria-expanded="true" title="{{ __('Send Message') }}">
            <i class="bx bx-plus"></i>
        </button>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 rounded-3 mb-3 py-2 px-3 small d-flex align-items-center gap-2">
            <i class="bx bx-check-circle fs-5"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger border-0 rounded-3 mb-3 py-2 px-3 small d-flex align-items-center gap-2">
            <i class="bx bx-error-circle fs-5"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <!-- Status Filter Tabs -->
    <div class="loans-tabs-scroller mb-3">
        <a href="{{ route('portal.astro-listens.index', ['status' => 'all']) }}"
           class="loans-tab-item {{ $statusFilter === 'all' ? 'active' : '' }}">
            <span>{{ __('All') }}</span>
            <span class="tab-count">{{ $allCount }}</span>
        </a>
        <a href="{{ route('portal.astro-listens.index', ['status' => 'pending']) }}"
           class="loans-tab-item {{ $statusFilter === 'pending' ? 'active' : '' }}">
            <span>{{ __('Pending') }}</span>
            <span class="tab-count">{{ $pendingCount }}</span>
        </a>
        <a href="{{ route('portal.astro-listens.index', ['status' => 'replied']) }}"
           class="loans-tab-item {{ $statusFilter === 'replied' ? 'active' : '' }}">
            <span>{{ __('Replied') }}</span>
            <span class="tab-count">{{ $repliedCount }}</span>
        </a>
    </div>

    <!-- Compose New Message Card -->
    <div class="collapse show mb-3" id="composeMessageBox">
        <div class="card border-0 shadow-sm" style="border-radius: 16px;">
            <div class="card-body p-3">
                <form method="POST" action="{{ route('portal.astro-listens.store') }}">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-1">{{ __('Subject') }}</label>
                        <input type="text" name="subject" class="form-control" style="border-radius: 10px;" required maxlength="255" placeholder="{{ __('Enter message subject...') }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">{{ __('Message') }}</label>
                        <textarea name="message" rows="3" class="form-control" style="border-radius: 10px;" required maxlength="3000" placeholder="{{ __('Write your message or complaint here...') }}"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary w-100" style="border-radius: 10px;">
                        <i class="bx bx-send me-1"></i> {{ __('Send Message') }}
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Messages List -->
    @forelse($filteredMessages as $msg)
        <div class="card border-0 shadow-sm mb-3" style="border-radius: 16px;">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div class="fw-bold text-dark">{{ $msg->subject }}</div>
                    @if($msg->status === 'replied')
                        <span class="badge bg-label-success rounded-pill">{{ __('Replied') }}</span>
                    @else
                        <span class="badge bg-label-warning rounded-pill">{{ __('Pending') }}</span>
                    @endif
                </div>

                <p class="text-secondary small mb-2">{{ $msg->message }}</p>

                <div class="text-muted" style="font-size: 0.75rem;">
                    <i class="bx bx-time-five me-1"></i>{{ $msg->created_at->format('Y-m-d H:i') }}
                </div>

                @if($msg->admin_reply)
                    <div class="mt-3 p-3" style="background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 12px;">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small fw-bold text-primary">
                                <i class="bx bx-reply me-1"></i> {{ __('Management Reply') }}
                            </span>
                            @if($msg->replied_at)
                                <small class="text-muted" style="font-size: 0.72rem;">{{ $msg->replied_at->format('Y-m-d H:i') }}</small>
                            @endif
                        </div>
                        <div class="small text-dark">{{ $msg->admin_reply }}</div>
                    </div>
                @endif
            </div>
        </div>
    @empty
        <div class="card border-0 shadow-sm" style="border-radius: 16px;">
            <div class="card-body text-center py-5 text-muted">
                <i class="bx bx-message-rounded-dots fs-1 mb-2 d-block opacity-50"></i>
                <div class="small">{{ __('No messages sent yet.') }}</div>
            </div>
        </div>
    @endforelse
</div>
@endsection
