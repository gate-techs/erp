@extends('layouts/contentNavbarLayout')

@section('title', __('Employee Deductions & Penalties Details') . ' - ' . $record->employee_name)

@section('page-style')
<style>
    @media print {
        .layout-menu, .layout-navbar, .footer, .no-print {
            display: none !important;
        }
        .content-wrapper, .container-xxl {
            padding: 0 !important;
            margin: 0 !important;
            max-width: 100% !important;
        }
        .card {
            box-shadow: none !important;
            border: 1px solid #cbd5e1 !important;
        }
    }
</style>
@endsection

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">

    <!-- Header & Actions -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-3 no-print">
        <h4 class="fw-bold py-1 mb-0">
            <span class="text-muted fw-light">{{ __('Human Resources') }} / {{ __('Deductions & Penalties Report') }} /</span>
            {{ $record->employee_name }}
        </h4>
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('hr.reports.payrolls.deductions-penalties', [
                'month'      => $resolvedDateRange['month'],
                'start_date' => $resolvedDateRange['start_date'],
                'end_date'   => $resolvedDateRange['end_date'],
            ]) }}" class="btn btn-outline-secondary">
                <i class="bx bx-arrow-back me-1"></i> {{ __('Back to Report') }}
            </a>
            <button type="button" class="btn btn-primary" onclick="window.print()">
                <i class="bx bx-printer me-1"></i> {{ __('Print') }}
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show no-print" role="alert">
            <i class="bx bx-check-circle me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <!-- Simple Key-Value Details Card -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-transparent border-bottom py-3">
            <h5 class="m-0 fw-bold text-dark">{{ __('Employee Deductions & Penalties Details') }}</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered align-top mb-0">
                <tbody>
                    <tr>
                        <th class="table-light" style="width: 220px;">{{ __('Employee Code') }}</th>
                        <td class="font-monospace fw-semibold">{{ $record->employee_code }}</td>
                    </tr>
                    <tr>
                        <th class="table-light">{{ __('Employee Name') }}</th>
                        <td class="fw-bold text-dark">
                            {{ $record->employee_name }}
                            @if($record->employee->department?->name)
                                <span class="text-muted fw-normal"> — {{ $record->employee->department->name }}</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th class="table-light">{{ __('Period') }}</th>
                        <td class="font-monospace">{{ $resolvedDateRange['start_date'] }} ← {{ $resolvedDateRange['end_date'] }}</td>
                    </tr>
                    <tr>
                        <th class="table-light">{{ __('Absence') }}</th>
                        <td>
                            @if($record->absence_count > 0)
                                <strong class="text-danger">{{ $record->absence_count }} {{ __('Day(s)') }}</strong>:
                                {{ $record->absence_days->map(fn($d) => "{$d->date} ({$d->day_name})")->implode(' ، ') }}
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th class="table-light">{{ __('Lateness') }}</th>
                        <td>
                            @if($record->late_count > 0)
                                <strong class="text-warning">{{ $record->late_count }} {{ __('Time(s)') }} ({{ $record->total_late_minutes }} {{ __('Min') }})</strong>:
                                {{ $record->late_details->map(fn($d) => "{$d->date} ({$d->day_name}) - {$d->late_minutes} " . __('Min') . " [{$d->check_in}]")->implode(' ، ') }}
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th class="table-light">{{ __('Missing Fingerprint') }}</th>
                        <td>
                            @if($record->missing_punch_count > 0)
                                <strong class="text-info">{{ $record->missing_punch_count }} {{ __('Time(s)') }}</strong>:
                                {{ $record->missing_punch_details->map(fn($d) => "{$d->date} ({$d->day_name}) - {$d->missing_label}")->implode(' ، ') }}
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th class="table-light">{{ __('Early Leave') }}</th>
                        <td>
                            @if($record->early_leave_count > 0)
                                <strong class="text-secondary">{{ $record->early_leave_count }} {{ __('Time(s)') }} ({{ $record->total_early_leave_minutes }} {{ __('Min') }})</strong>:
                                {{ $record->early_leave_details->map(fn($d) => "{$d->date} ({$d->day_name}) - {$d->early_leave_minutes} " . __('Min') . " [{$d->check_out}]")->implode(' ، ') }}
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th class="table-light">{{ __('Loan Installments') }}</th>
                        <td>
                            @if($record->loan_installments_count > 0)
                                <strong class="text-primary">{{ $record->loan_installments_count }} {{ __('Installment(s)') }} (-{{ number_format($record->loan_installments_total_amount, 2) }})</strong>:
                                {{ $record->loan_installments_details->map(fn($d) => "{$d->due_date} ({$d->day_name}): -" . number_format($d->amount, 2))->implode(' ، ') }}
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th class="table-light">{{ __('Penalties') }}</th>
                        <td>
                            @if($record->penalties_count > 0)
                                <strong class="text-danger">{{ $record->penalties_count }} {{ __('Penalty(ies)') }} (-{{ number_format($record->penalties_total_amount, 2) }})</strong>:
                                {{ $record->penalties_details->map(fn($p) => "{$p->date} ({$p->day_name}) - {$p->type_name} (-" . number_format($p->amount, 2) . ") - {$p->reason}")->implode(' ، ') }}
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th class="table-light">{{ __('Total Penalties') }}</th>
                        <td class="font-monospace fw-bold {{ $record->penalties_total_amount > 0 ? 'text-danger' : 'text-muted' }}">
                            {{ $record->penalties_total_amount > 0 ? '-' . number_format($record->penalties_total_amount, 2) : '-' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- HR & Executive Director (CEO) Opinions & Approvals -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-transparent border-bottom py-3">
            <h5 class="m-0 fw-bold text-dark">{{ __('Opinions & Approvals') }}</h5>
        </div>
        <div class="card-body pt-4">
            <form method="POST" action="{{ route('hr.reports.payrolls.deductions-penalties.approval', $record->employee_id) }}">
                @csrf
                <input type="hidden" name="month" value="{{ $resolvedDateRange['month'] }}">
                <input type="hidden" name="start_date" value="{{ $resolvedDateRange['start_date'] }}">
                <input type="hidden" name="end_date" value="{{ $resolvedDateRange['end_date'] }}">

                <div class="row g-4">
                    <!-- 1. HR Opinion & Approval -->
                    <div class="col-md-6">
                        <div class="border rounded p-3 h-100">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h6 class="fw-bold text-dark mb-0">{{ __('HR Opinion & Approval') }}</h6>
                                @if($approval?->hr_approved)
                                    <span class="badge bg-label-success">{{ __('Approved') }}</span>
                                @else
                                    <span class="badge bg-label-warning">{{ __('Pending') }}</span>
                                @endif
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">{{ __('HR Opinion') }}</label>
                                <textarea name="hr_opinion" rows="3" class="form-control" placeholder="{{ __('Write HR opinion or notes...') }}">{{ old('hr_opinion', $approval?->hr_opinion) }}</textarea>
                            </div>

                            @if($approval?->hr_approved && $approval->hrApprover)
                                <div class="text-muted small mb-2">
                                    {{ __('Approved By') }}: {{ $approval->hrApprover->name }} ({{ $approval->hr_approved_at?->format('Y-m-d H:i') }})
                                </div>
                            @endif

                            <div class="no-print">
                                @if($approval?->hr_approved)
                                    <button type="submit" name="action" value="unapprove_hr" class="btn btn-outline-danger btn-sm">
                                        {{ __('Cancel Approval') }}
                                    </button>
                                @else
                                    <button type="submit" name="action" value="approve_hr" class="btn btn-primary btn-sm">
                                        {{ __('HR Approval') }}
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- 2. Executive Director (CEO) Opinion & Approval -->
                    <div class="col-md-6">
                        <div class="border rounded p-3 h-100">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h6 class="fw-bold text-dark mb-0">{{ __('Executive Director Opinion & Approval') }}</h6>
                                @if($approval?->ceo_approved)
                                    <span class="badge bg-label-success">{{ __('Approved') }}</span>
                                @else
                                    <span class="badge bg-label-warning">{{ __('Pending') }}</span>
                                @endif
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">{{ __('Executive Director Opinion') }}</label>
                                <textarea name="ceo_opinion" rows="3" class="form-control" placeholder="{{ __('Write Executive Director opinion or decision...') }}">{{ old('ceo_opinion', $approval?->ceo_opinion) }}</textarea>
                            </div>

                            @if($approval?->ceo_approved && $approval->ceoApprover)
                                <div class="text-muted small mb-2">
                                    {{ __('Approved By') }}: {{ $approval->ceoApprover->name }} ({{ $approval->ceo_approved_at?->format('Y-m-d H:i') }})
                                </div>
                            @endif

                            <div class="no-print">
                                @if($approval?->ceo_approved)
                                    <button type="submit" name="action" value="unapprove_ceo" class="btn btn-outline-danger btn-sm">
                                        {{ __('Cancel Approval') }}
                                    </button>
                                @else
                                    <button type="submit" name="action" value="approve_ceo" class="btn btn-primary btn-sm">
                                        {{ __('Executive Director Approval') }}
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end mt-4 no-print">
                    <button type="submit" name="action" value="save_opinions" class="btn btn-primary">
                        {{ __('Save Opinions & Approvals') }}
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
