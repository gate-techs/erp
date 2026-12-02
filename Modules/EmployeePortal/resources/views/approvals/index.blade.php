@extends('employeeportal::layouts.master')

@section('title', __('Pending Approvals'))

@section('content')
<div class="container py-3" style="max-width: 640px;">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h5 class="mb-0 fw-bold">
            <i class="bx bx-check-shield text-primary me-1"></i>
            {{ __('Pending Approvals') }}
        </h5>
        <span class="badge bg-primary rounded-pill">{{ $pendingSteps->count() }}</span>
    </div>

    @if(session('success'))
        <div class="alert alert-success py-2 small">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger py-2 small">{{ session('error') }}</div>
    @endif

    @forelse($pendingSteps as $step)
        @php
            $req = $step->approvable;
            $isLeave = $req instanceof \Modules\HR\Models\LeaveRequest;
            $isClearance = $req instanceof \Modules\HR\Models\ExitClearance;
            $typeKey = $isClearance ? 'clearance' : ($isLeave ? 'leave' : 'permission');
            $typeLabel = $isClearance ? __('Exit Clearance') : ($isLeave ? __('Leave Request') : __('Permission Request'));
            $empName = $req->employee?->name ?? $req->employee?->full_name ?? __('Employee');
        @endphp
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div>
                        <span class="badge {{ $isLeave ? 'bg-label-info' : 'bg-label-warning' }} mb-1">{{ $typeLabel }}</span>
                        <h6 class="mb-0 fw-bold">{{ $empName }}</h6>
                        <small class="text-muted">{{ $step->step_name ?: (__('Step') . ' ' . $step->step_order) }}</small>
                    </div>
                    <small class="text-muted">{{ $req->created_at?->diffForHumans() }}</small>
                </div>

                @if($isLeave)
                    <div class="small text-muted mb-2">
                        <i class="bx bx-calendar me-1"></i>
                        {{ $req->start_date?->format('Y-m-d') }} &rarr; {{ $req->end_date?->format('Y-m-d') }}
                        ({{ $req->days_count }} {{ __('Days') }})
                    </div>
                @else
                    <div class="small text-muted mb-2">
                        <i class="bx bx-time-five me-1"></i>
                        {{ $req->date?->format('Y-m-d') }} ({{ $req->from_time }} - {{ $req->to_time }})
                    </div>
                @endif

                @if(!empty($req->reason))
                    <p class="small bg-light p-2 rounded mb-3">{{ $req->reason }}</p>
                @endif

                <div class="d-flex gap-2">
                    <form method="POST" action="{{ route('portal.approvals.approve', [$typeKey, $req->id]) }}" class="flex-grow-1">
                        @csrf
                        <button type="submit" class="btn btn-success btn-sm w-100">
                            <i class="bx bx-check me-1"></i>{{ __('Approve') }}
                        </button>
                    </form>
                    <button type="button" class="btn btn-outline-danger btn-sm flex-grow-1" data-bs-toggle="collapse" data-bs-target="#rejectBox{{ $step->id }}">
                        <i class="bx bx-x me-1"></i>{{ __('Reject') }}
                    </button>
                </div>

                <div class="collapse mt-2" id="rejectBox{{ $step->id }}">
                    <form method="POST" action="{{ route('portal.approvals.reject', [$typeKey, $req->id]) }}">
                        @csrf
                        <div class="input-group input-group-sm">
                            <input type="text" name="rejection_reason" class="form-control" placeholder="{{ __('Rejection reason...') }}" required>
                            <button type="submit" class="btn btn-danger">{{ __('Confirm') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @empty
        <div class="text-center py-5 text-muted">
            <i class="bx bx-check-circle fs-1 d-block mb-2 text-success"></i>
            <p class="mb-0">{{ __('No pending approvals at the moment.') }}</p>
        </div>
    @endforelse
</div>
@endsection
