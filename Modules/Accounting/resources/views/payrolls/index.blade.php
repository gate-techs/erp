@extends('layouts/contentNavbarLayout')

@section('title', __('Accounting Payrolls') . ' - ' . config('variables.templateName'))

@section('content')
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-wallet text-primary font-24"></i>
            <span>{{ __('Accounting Payrolls') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Accounting Payrolls') }}</li>
            </ol>
        </nav>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif
@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

<div class="card border-0 shadow-sm">
    <div class="card-header border-bottom py-3 d-flex align-items-center justify-content-between">
        <h6 class="mb-0 fw-bold">{{ __('HR-Approved Payroll Runs') }}</h6>
        <span class="badge bg-label-primary">{{ $payrolls->total() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>{{ __('Payroll Number') }}</th>
                    <th>{{ __('Title') }}</th>
                    <th>{{ __('Month') }}</th>
                    <th class="text-center">{{ __('Employees') }}</th>
                    <th class="text-end">{{ __('Total Net') }}</th>
                    <th class="text-center">{{ __('Accounting Status') }}</th>
                    <th class="text-center">{{ __('Journal Entries') }}</th>
                    <th class="text-center">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payrolls as $p)
                    <tr>
                        <td class="fw-semibold">{{ $p->payroll_number }}</td>
                        <td>{{ $p->title }}</td>
                        <td>{{ $p->payroll_month }}</td>
                        <td class="text-center">{{ $p->employees_count }}</td>
                        <td class="text-end fw-bold text-primary">{{ number_format((float) $p->total_net, 3) }}</td>
                        <td class="text-center">
                            @if($p->status === \Modules\HR\Enums\PayrollStatus::PAID)
                                <span class="badge bg-label-success">{{ __('Paid / Disbursed') }}</span>
                            @elseif(!empty($p->accounting_approved_at))
                                <span class="badge bg-label-info">{{ __('Accounting Approved - Ready to Disburse') }}</span>
                            @else
                                <span class="badge bg-label-warning">{{ __('Awaiting Accounting Approval') }}</span>
                            @endif
                        </td>
                        <td class="text-center">
                            @if($p->accrual_journal_entry_id)
                                <a href="{{ route('accounting.journal-entries.show', $p->accrual_journal_entry_id) }}" class="badge bg-label-info me-1" target="_blank">
                                    {{ __('Accrual Entry') }} #{{ $p->accrual_journal_entry_id }}
                                </a>
                            @endif
                            @if($p->payment_journal_entry_id)
                                <a href="{{ route('accounting.journal-entries.show', $p->payment_journal_entry_id) }}" class="badge bg-label-success" target="_blank">
                                    {{ __('Payment Entry') }} #{{ $p->payment_journal_entry_id }}
                                </a>
                            @endif
                            @if(!$p->accrual_journal_entry_id && !$p->payment_journal_entry_id)
                                <span class="text-muted small">-</span>
                            @endif
                        </td>
                        <td class="text-center">
                            <a href="{{ route('accounting.payrolls.show', $p->id) }}" class="btn btn-sm btn-primary">
                                <i class="bx bx-show me-1"></i>{{ __('Review & Action') }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center py-5 text-muted">
                            {{ __('No HR-approved payroll runs available for accounting yet.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($payrolls->hasPages())
        <div class="card-footer border-top">
            {{ $payrolls->links() }}
        </div>
    @endif
</div>
@endsection
