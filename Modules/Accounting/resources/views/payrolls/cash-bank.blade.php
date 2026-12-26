@extends('layouts/contentNavbarLayout')

@php
    $isAr = app()->getLocale() === 'ar';
    $sumTotals = $summary['totals'];
    $sumBranches = $summary['branches'];
@endphp

@section('title', ($isAr ? 'توزيع الكاش والبنك' : 'Cash & Bank Breakdown') . ' - ' . $payroll->payroll_number)

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-buildings text-primary font-24"></i>
            <span>{{ $isAr ? 'توزيع الكاش والبنك حسب الفروع و Head Office' : 'Cash & Bank Breakdown by Branch & Head Office' }}</span>
            <span class="badge bg-label-secondary fs-6">{{ $payroll->payroll_number }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('accounting.payrolls.index') }}">{{ __('Accounting Payrolls') }}</a></li>
                <li class="breadcrumb-item active">{{ $isAr ? 'توزيع الكاش والبنك' : 'Cash & Bank' }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('accounting.payrolls.detailed', $payroll->id) }}" class="btn btn-outline-info">
            <i class="bx bx-list-ul me-1"></i>{{ $isAr ? 'الكشف التفصيلي' : 'Detailed Sheet' }}
        </a>
        <a href="{{ route('accounting.payrolls.summary', $payroll->id) }}" class="btn btn-outline-success">
            <i class="bx bx-spreadsheet me-1"></i>{{ $isAr ? 'كشف إجمالي الرواتب' : 'Salaries Summary' }}
        </a>
        <a href="{{ route('accounting.payrolls.index') }}" class="btn btn-outline-secondary">
            <i class="bx bx-arrow-back me-1"></i>{{ $isAr ? 'رجوع' : 'Back' }}
        </a>
    </div>
</div>

<!-- Grand Totals KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <span class="text-muted small">{{ $isAr ? 'توتال الكاش (Cash)' : 'Total Cash' }}</span>
                    <h4 class="fw-bold text-warning mb-0 mt-1">{{ number_format((float) $sumTotals['cash_total'], 3) }}</h4>
                </div>
                <span class="badge bg-label-warning fs-6">{{ $sumTotals['cash_count'] }} {{ $isAr ? 'موظف' : 'Emp' }}</span>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <span class="text-muted small">{{ $isAr ? 'توتال البنك (Bank)' : 'Total Bank' }}</span>
                    <h4 class="fw-bold text-primary mb-0 mt-1">{{ number_format((float) $sumTotals['bank_total'], 3) }}</h4>
                </div>
                <span class="badge bg-label-primary fs-6">{{ $sumTotals['bank_count'] }} {{ $isAr ? 'موظف' : 'Emp' }}</span>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <span class="text-muted small">{{ $isAr ? 'الإجمالي الكلي (كاش + بنك)' : 'Grand Total (Cash + Bank)' }}</span>
                    <h4 class="fw-bold text-success mb-0 mt-1">{{ number_format((float) $sumTotals['total_net'], 3) }}</h4>
                </div>
                <span class="badge bg-label-success fs-6">{{ $sumTotals['total_count'] }} {{ $isAr ? 'موظف' : 'Emp' }}</span>
            </div>
        </div>
    </div>
</div>

<!-- Branch & Head Office DataTable -->
<div class="card shadow-sm border-0">
    <div class="card-datatable table-responsive">
        <table id="accCashBankTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th>{{ $isAr ? 'الفرع / الموقع' : 'Branch / Location' }}</th>
                    <th class="text-center">{{ $isAr ? 'عدد الكاش' : 'Cash Count' }}</th>
                    <th class="text-end">{{ $isAr ? 'إجمالي الكاش' : 'Cash Total' }}</th>
                    <th class="text-center">{{ $isAr ? 'عدد البنك' : 'Bank Count' }}</th>
                    <th class="text-end">{{ $isAr ? 'إجمالي البنك' : 'Bank Total' }}</th>
                    <th class="text-center">{{ $isAr ? 'إجمالي الموظفين' : 'Total Employees' }}</th>
                    <th class="text-end">{{ $isAr ? 'إجمالي الصافي' : 'Total Net' }}</th>
                    <th class="text-center" style="width:120px">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($sumBranches as $br)
                    <tr>
                        <td class="fw-semibold">
                            @if($br['is_head_office'])
                                <span class="badge bg-label-dark me-1">HO</span>
                            @endif
                            {{ $br['label'] }}
                        </td>
                        <td class="text-center"><span class="badge bg-label-warning">{{ $br['cash_count'] }}</span></td>
                        <td class="text-end">{{ number_format((float) $br['cash_total'], 3) }}</td>
                        <td class="text-center"><span class="badge bg-label-primary">{{ $br['bank_count'] }}</span></td>
                        <td class="text-end">{{ number_format((float) $br['bank_total'], 3) }}</td>
                        <td class="text-center fw-bold">{{ $br['total_count'] }}</td>
                        <td class="text-end fw-bold text-success">{{ number_format((float) $br['total_net'], 3) }}</td>
                        <td class="text-center">
                            <div class="d-inline-flex gap-1">
                                <a href="{{ route('accounting.payrolls.detailed', ['id' => $payroll->id, 'location' => $br['key']]) }}" class="btn btn-icon btn-sm btn-outline-primary" title="{{ $isAr ? 'الكشف التفصيلي' : 'Detailed Sheet' }}">
                                    <i class="icon-base bx bx-list-ul"></i>
                                </a>
                                <a href="{{ route('accounting.payrolls.summary', ['id' => $payroll->id, 'location' => $br['key']]) }}" class="btn btn-icon btn-sm btn-outline-success" title="{{ $isAr ? 'كشف إجمالي الرواتب' : 'Salaries Summary' }}">
                                    <i class="icon-base bx bx-spreadsheet"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="table-light fw-bold">
                <tr>
                    <td>{{ $isAr ? 'الإجمالي الكلي' : 'Grand Total' }}</td>
                    <td class="text-center">{{ $sumTotals['cash_count'] }}</td>
                    <td class="text-end text-warning">{{ number_format((float) $sumTotals['cash_total'], 3) }}</td>
                    <td class="text-center">{{ $sumTotals['bank_count'] }}</td>
                    <td class="text-end text-primary">{{ number_format((float) $sumTotals['bank_total'], 3) }}</td>
                    <td class="text-center">{{ $sumTotals['total_count'] }}</td>
                    <td class="text-end text-success">{{ number_format((float) $sumTotals['total_net'], 3) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    if ($ && $.fn.DataTable) {
        $('#accCashBankTable').DataTable({
            paging: false,
            info: false,
            columnDefs: [{ targets: 7, orderable: false, searchable: false }],
            language: {
                search: '',
                searchPlaceholder: "{{ __('Search...') }}"
            }
        });
    }
});
</script>
@endsection
