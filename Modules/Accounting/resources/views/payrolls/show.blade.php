@extends('layouts/contentNavbarLayout')

@section('title', $payroll->payroll_number . ' - ' . __('Accounting Payrolls'))

@section('content')
@php
    $isPaid = $payroll->status === \Modules\HR\Enums\PayrollStatus::PAID;
    $isAccountingApproved = !empty($payroll->accounting_approved_at);
    $canEditItems = !$isPaid && !$isAccountingApproved;
@endphp

<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-wallet text-primary font-24"></i>
            <span>{{ $payroll->title }}</span>
            <span class="badge bg-label-secondary fs-6">{{ $payroll->payroll_number }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('accounting.payrolls.index') }}">{{ __('Accounting Payrolls') }}</a></li>
                <li class="breadcrumb-item active">{{ $payroll->payroll_number }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex flex-wrap gap-2">
        @if($canEditItems)
            <form method="POST" action="{{ route('accounting.payrolls.return-to-hr', $payroll->id) }}" onsubmit="return confirm('{{ __('Return this payroll to HR for revision?') }}')">
                @csrf
                <button type="submit" class="btn btn-outline-warning">
                    <i class="bx bx-undo me-1"></i>{{ __('Return to HR') }}
                </button>
            </form>
            <button type="button" class="btn btn-info" data-bs-toggle="modal" data-bs-target="#accountingApproveModal">
                <i class="bx bx-check-circle me-1"></i>{{ __('Accounting Approve (Accrual Entry)') }}
            </button>
        @endif

        @if(!$isPaid)
            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#accountingDisburseModal">
                <i class="bx bx-money me-1"></i>{{ __('Disburse Payroll (Payment Entry)') }}
            </button>
        @endif

        @if($payroll->accrual_journal_entry_id)
            <a href="{{ route('accounting.journal-entries.show', $payroll->accrual_journal_entry_id) }}" class="btn btn-outline-info" target="_blank">
                <i class="bx bx-receipt me-1"></i>{{ __('Accrual Entry') }} #{{ $payroll->accrual_journal_entry_id }}
            </a>
        @endif
        @if($payroll->payment_journal_entry_id)
            <a href="{{ route('accounting.journal-entries.show', $payroll->payment_journal_entry_id) }}" class="btn btn-outline-success" target="_blank">
                <i class="bx bx-receipt me-1"></i>{{ __('Payment Entry') }} #{{ $payroll->payment_journal_entry_id }}
            </a>
        @endif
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

<!-- Summary KPIs -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <span class="text-muted small">{{ __('Total Gross') }}</span>
                <h4 class="fw-bold mb-0 mt-1" id="acc_total_gross">{{ number_format((float) $payroll->total_gross, 3) }}</h4>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <span class="text-muted small">{{ __('Total Deductions') }}</span>
                <h4 class="fw-bold text-danger mb-0 mt-1" id="acc_total_deductions">{{ number_format((float) $payroll->total_deductions, 3) }}</h4>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <span class="text-muted small">{{ __('Loans Deduction') }}</span>
                <h4 class="fw-bold text-warning mb-0 mt-1">{{ number_format((float) $payroll->total_loans_deduction, 3) }}</h4>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <span class="text-muted small">{{ __('Total Net') }}</span>
                <h4 class="fw-bold text-success mb-0 mt-1" id="acc_total_net">{{ number_format((float) $payroll->total_net, 3) }}</h4>
            </div>
        </div>
    </div>
</div>

<!-- Payroll Items Table -->
<div class="card border-0 shadow-sm">
    <div class="card-header border-bottom py-3 d-flex align-items-center justify-content-between">
        <h6 class="mb-0 fw-bold">{{ __('Payroll Items') }} ({{ $payroll->items->count() }})</h6>
        @if($canEditItems)
            <span class="text-muted small"><i class="bx bx-edit-alt me-1"></i>{{ __('You can edit amounts directly before Accounting Approval.') }}</span>
        @endif
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>{{ __('Employee') }}</th>
                    <th class="text-end">{{ __('Basic Salary') }}</th>
                    <th class="text-end">{{ __('Allowances') }}</th>
                    <th class="text-end">{{ __('Overtime') }}</th>
                    <th class="text-end">{{ __('Rewards') }}</th>
                    <th class="text-end">{{ __('Deductions') }}</th>
                    <th class="text-end">{{ __('Net Salary') }}</th>
                    @if($canEditItems)
                        <th class="text-center">{{ __('Save') }}</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach($payroll->items as $idx => $item)
                    <tr data-item-id="{{ $item->id }}">
                        <td>{{ $idx + 1 }}</td>
                        <td>
                            <div class="fw-semibold">{{ $item->employee?->full_name ?? '-' }}</div>
                            <small class="text-muted">{{ $item->employee?->employee_code }}</small>
                        </td>
                        @if($canEditItems)
                            <td style="width: 110px;"><input type="number" step="0.001" class="form-control form-control-sm text-end acc-field" data-field="basic_salary" value="{{ number_format((float)$item->basic_salary, 3, '.', '') }}"></td>
                            <td style="width: 110px;"><input type="number" step="0.001" class="form-control form-control-sm text-end acc-field" data-field="allowances_amount" value="{{ number_format((float)$item->allowances_amount, 3, '.', '') }}"></td>
                            <td style="width: 110px;"><input type="number" step="0.001" class="form-control form-control-sm text-end acc-field" data-field="overtime_amount" value="{{ number_format((float)$item->overtime_amount, 3, '.', '') }}"></td>
                            <td style="width: 110px;"><input type="number" step="0.001" class="form-control form-control-sm text-end acc-field" data-field="rewards_amount" value="{{ number_format((float)$item->rewards_amount, 3, '.', '') }}"></td>
                            <td style="width: 110px;"><input type="number" step="0.001" class="form-control form-control-sm text-end text-danger acc-field" data-field="other_deductions" value="{{ number_format((float)$item->total_deductions, 3, '.', '') }}"></td>
                            <td class="text-end fw-bold text-success acc-row-net">{{ number_format((float)$item->net_salary, 3) }}</td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm btn-outline-primary btn-save-acc-item" data-item-id="{{ $item->id }}">
                                    <i class="bx bx-save"></i>
                                </button>
                            </td>
                        @else
                            <td class="text-end">{{ number_format((float)$item->basic_salary, 3) }}</td>
                            <td class="text-end">{{ number_format((float)$item->allowances_amount, 3) }}</td>
                            <td class="text-end">{{ number_format((float)$item->overtime_amount, 3) }}</td>
                            <td class="text-end">{{ number_format((float)$item->rewards_amount, 3) }}</td>
                            <td class="text-end text-danger">{{ number_format((float)$item->total_deductions, 3) }}</td>
                            <td class="text-end fw-bold text-success">{{ number_format((float)$item->net_salary, 3) }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<!-- Modal 1: Accounting Approval (Accrual Journal Entry) -->
<div class="modal fade" id="accountingApproveModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('accounting.payrolls.approve', $payroll->id) }}" class="modal-content">
            @csrf
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold">{{ __('Accounting Approve (Accrual Entry)') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">{{ __('Entity') }}</label>
                    <select name="entity_id" class="form-select" required>
                        @foreach($entities as $entity)
                            <option value="{{ $entity->id }}">{{ $entity->name ?? $entity->code }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Journal') }}</label>
                    <select name="journal_id" class="form-select" required>
                        @foreach($journals as $journal)
                            <option value="{{ $journal->id }}">{{ $journal->name ?? $journal->code }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Salary Expense Account (Debit)') }}</label>
                    <select name="salary_expense_account_id" class="form-select" required>
                        <option value="">{{ __('-- Select Account --') }}</option>
                        @foreach($accounts as $acc)
                            <option value="{{ $acc->id }}">{{ $acc->code }} - {{ $acc->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Accrued Salaries Payable Account (Credit)') }}</label>
                    <select name="payable_account_id" class="form-select" required>
                        <option value="">{{ __('-- Select Account --') }}</option>
                        @foreach($accounts as $acc)
                            <option value="{{ $acc->id }}">{{ $acc->code }} - {{ $acc->name }}</option>
                        @endforeach
                    </select>
                </div>
                @if((float)$payroll->total_loans_deduction > 0)
                    <div class="mb-3">
                        <label class="form-label">{{ __('Employee Loans Account (Credit - Optional)') }}</label>
                        <select name="loans_account_id" class="form-select">
                            <option value="">{{ __('-- Optional --') }}</option>
                            @foreach($accounts as $acc)
                                <option value="{{ $acc->id }}">{{ $acc->code }} - {{ $acc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="mb-0">
                    <label class="form-label">{{ __('Entry Date') }}</label>
                    <input type="date" name="entry_date" class="form-control" value="{{ now()->toDateString() }}">
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
                <button type="submit" class="btn btn-info">{{ __('Approve & Post Accrual Entry') }}</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 2: Disburse Payroll (Payment Journal Entry) -->
<div class="modal fade" id="accountingDisburseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('accounting.payrolls.disburse', $payroll->id) }}" class="modal-content">
            @csrf
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold">{{ __('Disburse Payroll (Payment Entry)') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">{{ __('Entity') }}</label>
                    <select name="entity_id" class="form-select" required>
                        @foreach($entities as $entity)
                            <option value="{{ $entity->id }}">{{ $entity->name ?? $entity->code }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Journal') }}</label>
                    <select name="journal_id" class="form-select" required>
                        @foreach($journals as $journal)
                            <option value="{{ $journal->id }}">{{ $journal->name ?? $journal->code }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Debit Account (Accrued Salaries Payable / Expense)') }}</label>
                    <select name="debit_account_id" class="form-select" required>
                        <option value="">{{ __('-- Select Account --') }}</option>
                        @foreach($accounts as $acc)
                            <option value="{{ $acc->id }}">{{ $acc->code }} - {{ $acc->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Credit Account (Bank / Cash)') }}</label>
                    <select name="credit_account_id" class="form-select" required>
                        <option value="">{{ __('-- Select Account --') }}</option>
                        @foreach($accounts as $acc)
                            <option value="{{ $acc->id }}">{{ $acc->code }} - {{ $acc->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-0">
                    <label class="form-label">{{ __('Payment Date') }}</label>
                    <input type="date" name="entry_date" class="form-control" value="{{ now()->toDateString() }}">
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
                <button type="submit" class="btn btn-success">{{ __('Disburse & Post Payment Entry') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.btn-save-acc-item').forEach(btn => {
        btn.addEventListener('click', function () {
            const itemId = this.dataset.itemId;
            const row = this.closest('tr');
            const payload = { _token: '{{ csrf_token() }}', _method: 'PUT' };
            row.querySelectorAll('.acc-field').forEach(input => {
                payload[input.dataset.field] = input.value;
            });

            this.disabled = true;
            fetch(`{{ url('accounting/payrolls/' . $payroll->id . '/items') }}/${itemId}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify(payload)
            })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    location.reload();
                } else {
                    alert(res.message || 'Error');
                }
            })
            .finally(() => { this.disabled = false; });
        });
    });
});
</script>
@endsection
