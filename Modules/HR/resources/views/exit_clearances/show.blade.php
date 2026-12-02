@extends('layouts/contentNavbarLayout')

@section('title', __('Clearance Details') . ' - ' . $clearance->clearance_code)

@section('content')
<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1">
            <a href="{{ route('hr.exit-clearances.index') }}" class="btn btn-icon btn-outline-secondary btn-sm rounded-circle">
                <i class="bx bx-arrow-back font-16"></i>
            </a>
            <h4 class="fw-bold mb-0 text-heading">
                {{ __('Exit Clearance') }}: <span class="text-primary">{{ $clearance->clearance_code }}</span>
            </h4>
            <span class="badge {{ $clearance->status?->badgeClass() ?? 'bg-label-primary' }} ms-2">
                {{ $clearance->status?->label() ?? $clearance->status }}
            </span>
        </div>
        <p class="text-muted mb-0 small">{{ __('Review department sign-offs, asset returns, and execute final settlement.') }}</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('hr.exit-clearances.print', $clearance->id) }}" target="_blank" class="btn btn-outline-secondary d-flex align-items-center gap-1 shadow-sm">
            <i class="bx bx-printer font-16"></i>
            <span>{{ __('Print Clearance Form') }}</span>
        </a>
        @if($clearance->status != \Modules\HR\Enums\ExitClearanceStatus::CLEARED)
            <button type="button" class="btn btn-success d-flex align-items-center gap-1 shadow-sm" data-bs-toggle="modal" data-bs-target="#finalizeModal">
                <i class="bx bx-check-double font-16"></i>
                <span>{{ __('Finalize & Clear Employee') }}</span>
            </button>
        @endif
    </div>
</div>

<div class="row g-4">
    <!-- Left Column: Employee & Financial Overview -->
    <div class="col-12 col-lg-4">
        <!-- Employee Profile Card -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-3 pb-3 border-bottom">
                    <div class="avatar avatar-lg">
                        <span class="avatar-initial rounded-circle bg-label-primary font-20">
                            {{ mb_substr($clearance->employee?->name ?? 'E', 0, 1) }}
                        </span>
                    </div>
                    <div>
                        <h5 class="fw-bold mb-1 text-heading">{{ $clearance->employee?->name ?? '-' }}</h5>
                        <span class="badge bg-label-secondary">{{ $clearance->employee?->employee_code ?? '' }}</span>
                    </div>
                </div>

                <ul class="list-unstyled mb-0 d-flex flex-column gap-2 small">
                    <li class="d-flex justify-content-between">
                        <span class="text-muted">{{ __('Department') }}:</span>
                        <span class="fw-semibold text-heading">{{ $clearance->department?->name ?? '-' }}</span>
                    </li>
                    <li class="d-flex justify-content-between">
                        <span class="text-muted">{{ __('Job Title') }}:</span>
                        <span class="fw-semibold text-heading">{{ $clearance->jobTitle?->name ?? '-' }}</span>
                    </li>
                    <li class="d-flex justify-content-between">
                        <span class="text-muted">{{ __('Direct Manager') }}:</span>
                        <span class="fw-semibold text-heading">{{ $clearance->employee?->manager?->name ?? __('Not Assigned') }}</span>
                    </li>
                    <li class="d-flex justify-content-between">
                        <span class="text-muted">{{ __('Hire Date') }}:</span>
                        <span class="fw-semibold">{{ $clearance->employee?->hire_date?->format('Y-m-d') ?? '-' }}</span>
                    </li>
                    <li class="d-flex justify-content-between">
                        <span class="text-muted">{{ __('Last Working Day') }}:</span>
                        <span class="fw-bold text-danger">{{ $clearance->last_working_day?->format('Y-m-d') }}</span>
                    </li>
                    <li class="d-flex justify-content-between">
                        <span class="text-muted">{{ __('Leaving Reason') }}:</span>
                        @php
                            $reasonsMap = [
                                'resignation'     => __('Resignation'),
                                'contract_expiry' => __('Contract Expiry'),
                                'termination'     => __('Employer Termination'),
                                'retirement'      => __('Retirement'),
                                'other'           => __('Other'),
                            ];
                        @endphp
                        <span class="badge bg-label-info">{{ $reasonsMap[$clearance->leaving_reason] ?? __($clearance->leaving_reason) }}</span>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Financial Summary Card -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-transparent border-bottom py-3">
                <h6 class="card-title mb-0 fw-bold d-flex align-items-center gap-2">
                    <i class="bx bx-wallet text-success font-18"></i>
                    <span>{{ __('Settlements & Financial Summary') }}</span>
                </h6>
            </div>
            <div class="card-body">
                <ul class="list-unstyled mb-3 d-flex flex-column gap-2 small">
                    <li class="d-flex justify-content-between">
                        <span class="text-muted">{{ __('End of Service Pay') }}:</span>
                        <span class="fw-bold text-success">{{ number_format($clearance->end_of_service_amount, 2) }}</span>
                    </li>
                    <li class="d-flex justify-content-between">
                        <span class="text-muted">{{ __('Remaining Leave Balance') }}:</span>
                        <span class="fw-semibold">{{ $clearance->leave_balance_days }} {{ __('Days') }}</span>
                    </li>
                    <li class="d-flex justify-content-between">
                        <span class="text-muted">{{ __('Outstanding Loans & Advances') }}:</span>
                        <span class="fw-bold text-danger">-{{ number_format($clearance->outstanding_loans_amount, 2) }}</span>
                    </li>
                    <li class="d-flex justify-content-between border-top pt-2">
                        <span class="fw-bold text-heading">{{ __('Estimated Net Settlement') }}:</span>
                        <span class="fw-bold text-primary font-16">{{ number_format($clearance->net_settlement_amount, 2) }}</span>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Right Column: Department Clearances & Checklists -->
    <div class="col-12 col-lg-8">
        @php
            $chainService = app(\Modules\HR\Services\ApprovalChainService::class);
            if ($chainService->isCustomChainEnabledFor('clearance') && $clearance->approvalSteps()->count() === 0) {
                $chainService->initializeChain($clearance, 'clearance');
            }
            $customSteps = $clearance->approvalSteps()->with(['approverUser', 'actor'])->get();
        @endphp

        @if($customSteps->isNotEmpty())
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-transparent border-bottom py-3 d-flex justify-content-between align-items-center">
                    <h6 class="card-title mb-0 fw-bold d-flex align-items-center gap-2">
                        <i class="bx bx-git-branch text-primary font-18"></i>
                        <span>{{ __('Resignation & Exit Clearance Approval Workflow') }}</span>
                    </h6>
                    <span class="badge bg-label-primary">
                        {{ $customSteps->where('status', 'approved')->count() }} / {{ $customSteps->count() }} {{ __('Approved') }}
                    </span>
                </div>
                <div class="card-body pt-3">
                    <div class="d-flex flex-column gap-2">
                        @foreach($customSteps as $step)
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-2 rounded border">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-primary rounded-pill">{{ $step->step_order }}</span>
                                    <div>
                                        <div class="fw-bold text-dark">{{ $step->step_name ?: __('Approval Step') }}</div>
                                        <small class="text-muted">
                                            @if($step->approver_type === 'user')
                                                {{ $step->approverUser?->name ?? '-' }}
                                            @else
                                                {{ $step->approver_role_name ?? '-' }}
                                            @endif
                                        </small>
                                    </div>
                                </div>
                                <div class="text-end">
                                    @if($step->status === 'approved')
                                        <span class="badge bg-label-success">{{ __('Approved') }}</span>
                                    @elseif($step->status === 'rejected')
                                        <span class="badge bg-label-danger">{{ __('Rejected') }}</span>
                                    @else
                                        <div class="d-flex align-items-center gap-1 justify-content-end">
                                            <span class="badge bg-label-warning me-1">{{ __('Pending') }}</span>
                                            <form action="{{ route('hr.exit-clearances.steps.act', [$clearance->id, $step->id]) }}" method="POST" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="decision" value="approved">
                                                <button type="submit" class="btn btn-sm btn-primary">
                                                    <i class="bx bx-check me-1"></i>{{ __('Approve') }}
                                                </button>
                                            </form>
                                            <form action="{{ route('hr.exit-clearances.steps.act', [$clearance->id, $step->id]) }}" method="POST" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="decision" value="rejected">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                                    <i class="bx bx-x me-1"></i>{{ __('Reject') }}
                                                </button>
                                            </form>
                                        </div>
                                    @endif
                                    @if($step->acted_at)
                                        <small class="d-block text-muted mt-1">{{ $step->actor?->name }} ({{ $step->acted_at->format('Y-m-d H:i') }})</small>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>

<!-- Finalize Modal -->
<div class="modal fade" id="finalizeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="{{ route('hr.exit-clearances.finalize', $clearance->id) }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold text-success d-flex align-items-center gap-2">
                        <i class="bx bx-check-circle font-22"></i>
                        <span>{{ __('Final Clearance Approval') }}</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning small mb-3">
                        <i class="bx bx-info-circle me-1"></i>
                        {{ __('This action will mark the clearance as Fully Cleared, update employee status to Resigned/Terminated, and auto-deactivate system login if enabled in HR policies.') }}
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('Final HR Sign-off Notes') }}</label>
                        <textarea name="final_notes" class="form-control" rows="3" placeholder="{{ __('Settlement check numbers, certificate issuance notes, etc.') }}"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn btn-success d-flex align-items-center gap-1">
                        <i class="bx bx-check font-18"></i>
                        <span>{{ __('Confirm Final Clearance') }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

