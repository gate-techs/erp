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

<div class="card shadow-sm border-0">
    <div class="card-datatable table-responsive">
        <table id="accPayrollsIndexTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th>{{ __('Payroll Number') }}</th>
                    <th>{{ __('Title') }}</th>
                    <th>{{ __('Month') }}</th>
                    <th class="text-center">{{ __('Employees') }}</th>
                    <th class="text-end">{{ __('Total Net') }}</th>
                    <th class="text-center">{{ __('Accounting Status') }}</th>
                    <th class="text-center">{{ __('Journal Entries') }}</th>
                    <th class="text-center" style="width:160px">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($payrolls as $p)
                    @php $isAr = app()->getLocale() === 'ar'; @endphp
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
                            <div class="d-inline-flex gap-1">
                                <a href="{{ route('accounting.payrolls.show', $p->id) }}" class="btn btn-icon btn-sm btn-outline-info" title="{{ __('Review & Action') }}">
                                    <i class="icon-base bx bx-show"></i>
                                </a>
                                <a href="{{ route('accounting.payrolls.cash-bank', $p->id) }}" class="btn btn-icon btn-sm btn-outline-warning" title="{{ $isAr ? 'توزيع الكاش والبنك (الفروع و Head Office)' : 'Cash & Bank Breakdown' }}">
                                    <i class="icon-base bx bx-buildings"></i>
                                </a>
                                <a href="{{ route('accounting.payrolls.detailed', $p->id) }}" class="btn btn-icon btn-sm btn-outline-primary" title="{{ $isAr ? 'الكشف التفصيلي للرواتب' : 'Detailed Payroll Sheet' }}">
                                    <i class="icon-base bx bx-list-ul"></i>
                                </a>
                                <a href="{{ route('accounting.payrolls.summary', $p->id) }}" class="btn btn-icon btn-sm btn-outline-success" title="{{ $isAr ? 'كشف إجمالي الرواتب' : 'Salaries Summary Sheet' }}">
                                    <i class="icon-base bx bx-spreadsheet"></i>
                                </a>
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
    if ($ && $.fn.DataTable) {
        $('#accPayrollsIndexTable').DataTable({
            pageLength: 25,
            order: [[2, 'desc']],
            columnDefs: [{ targets: 7, orderable: false, searchable: false }],
            language: {
                search: '',
                searchPlaceholder: "{{ __('Search...') }}",
                emptyTable: "{{ __('No HR-approved payroll runs available for accounting yet.') }}",
                paginate: {
                    previous: '<i class="bx bx-chevron-left"></i>',
                    next: '<i class="bx bx-chevron-right"></i>'
                }
            }
        });
    }
});
</script>
@endsection
