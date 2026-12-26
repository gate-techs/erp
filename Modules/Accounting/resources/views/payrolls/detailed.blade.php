@extends('layouts/contentNavbarLayout')

@php
    $isAr = app()->getLocale() === 'ar';
    $sumBranches = $summary['branches'];
    $meta = $summary['itemMeta'];
    $qs = array_filter([
        'location' => $filters['location'] !== 'all' ? $filters['location'] : null,
        'payment_method' => $filters['payment_method'] !== 'all' ? $filters['payment_method'] : null,
    ]);
    $totBasic = $totAllow = $totOt = $totRew = $totGross = $totDed = $totNet = 0.0;
@endphp

@section('title', ($isAr ? 'الكشف التفصيلي للرواتب' : 'Detailed Payroll Sheet') . ' - ' . $payroll->payroll_number)

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-list-ul text-info font-24"></i>
            <span>{{ $isAr ? 'الكشف التفصيلي للرواتب' : 'Detailed Payroll Sheet' }}</span>
            <span class="badge bg-label-secondary fs-6">{{ $payroll->payroll_number }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('accounting.payrolls.index') }}">{{ __('Accounting Payrolls') }}</a></li>
                <li class="breadcrumb-item active">{{ $isAr ? 'الكشف التفصيلي' : 'Detailed Sheet' }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('accounting.payrolls.print-detailed', array_merge(['id' => $payroll->id], $qs)) }}" target="_blank" class="btn btn-primary">
            <i class="bx bx-printer me-1"></i>{{ $isAr ? 'طباعة' : 'Print' }}
        </a>
        <a href="{{ route('accounting.payrolls.export-detailed', array_merge(['id' => $payroll->id], $qs)) }}" class="btn btn-success">
            <i class="bx bx-spreadsheet me-1"></i>{{ $isAr ? 'تصدير Excel' : 'Export Excel' }}
        </a>
        <a href="{{ route('accounting.payrolls.index') }}" class="btn btn-outline-secondary">
            <i class="bx bx-arrow-back me-1"></i>{{ $isAr ? 'رجوع' : 'Back' }}
        </a>
    </div>
</div>

<!-- Filter Form -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('accounting.payrolls.detailed', $payroll->id) }}" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small mb-1">{{ $isAr ? 'الفرع / الإدارة الرئيسية' : 'Branch / Head Office' }}</label>
                <select name="location" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" {{ $filters['location'] === 'all' ? 'selected' : '' }}>{{ $isAr ? 'الكل (الفروع + Head Office)' : 'All' }}</option>
                    @foreach($sumBranches as $br)
                        <option value="{{ $br['key'] }}" {{ $filters['location'] === $br['key'] ? 'selected' : '' }}>{{ $br['label'] }} ({{ $br['total_count'] }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">{{ $isAr ? 'طريقة الصرف' : 'Payment Method' }}</label>
                <select name="payment_method" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" {{ $filters['payment_method'] === 'all' ? 'selected' : '' }}>{{ $isAr ? 'الكل (كاش + بنك)' : 'All (Cash + Bank)' }}</option>
                    <option value="cash" {{ $filters['payment_method'] === 'cash' ? 'selected' : '' }}>{{ $isAr ? 'كاش فقط' : 'Cash Only' }}</option>
                    <option value="bank" {{ $filters['payment_method'] === 'bank' ? 'selected' : '' }}>{{ $isAr ? 'بنك فقط' : 'Bank Only' }}</option>
                </select>
            </div>
            <div class="col-md-2">
                <a href="{{ route('accounting.payrolls.detailed', $payroll->id) }}" class="btn btn-sm btn-outline-secondary w-100">{{ $isAr ? 'إعادة ضبط' : 'Reset' }}</a>
            </div>
        </form>
    </div>
</div>

<!-- Detailed DataTable -->
<div class="card shadow-sm border-0">
    <div class="card-datatable table-responsive">
        <table id="accDetailedTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th class="text-center" style="width:50px">#</th>
                    <th>{{ $isAr ? 'رقمه' : 'Code' }}</th>
                    <th>{{ $isAr ? 'اسم الموظف' : 'Employee Name' }}</th>
                    <th>{{ $isAr ? 'الفرع / الموقع' : 'Branch' }}</th>
                    <th class="text-center">{{ $isAr ? 'الصرف' : 'Method' }}</th>
                    <th>{{ $isAr ? 'البنك' : 'Bank' }}</th>
                    <th>{{ $isAr ? 'الآيبان' : 'IBAN' }}</th>
                    <th class="text-end">{{ $isAr ? 'الأساسي' : 'Basic' }}</th>
                    <th class="text-end">{{ $isAr ? 'البدلات' : 'Allowances' }}</th>
                    <th class="text-end">{{ $isAr ? 'الإضافي' : 'Overtime' }}</th>
                    <th class="text-end">{{ $isAr ? 'المكافآت' : 'Rewards' }}</th>
                    <th class="text-end">{{ $isAr ? 'الإجمالي' : 'Gross' }}</th>
                    <th class="text-end">{{ $isAr ? 'الخصومات' : 'Deductions' }}</th>
                    <th class="text-end">{{ $isAr ? 'صافي الراتب' : 'Net Salary' }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $idx => $item)
                    @php
                        $m = $meta[$item->id];
                        $totBasic += (float) $item->basic_salary;
                        $totAllow += (float) $item->allowances_amount;
                        $totOt    += (float) $item->overtime_amount;
                        $totRew   += (float) $item->rewards_amount;
                        $totGross += (float) $item->gross_salary;
                        $totDed   += (float) $item->total_deductions;
                        $totNet   += (float) $item->net_salary;
                    @endphp
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td class="font-monospace small">{{ $m['employee_code'] }}</td>
                        <td class="fw-semibold">{{ $m['employee_name'] }}</td>
                        <td class="small">{{ $m['location_label'] }}</td>
                        <td class="text-center">
                            @if($m['is_cash'])
                                <span class="badge bg-label-warning">{{ $isAr ? 'كاش' : 'Cash' }}</span>
                            @else
                                <span class="badge bg-label-primary">{{ $isAr ? 'بنك' : 'Bank' }}</span>
                            @endif
                        </td>
                        <td class="small">{{ $item->bank_name ?: ($m['is_cash'] ? ($isAr ? 'كاش' : 'Cash') : '-') }}</td>
                        <td class="font-monospace small" dir="ltr">{{ $m['iban'] }}</td>
                        <td class="text-end">{{ number_format((float) $item->basic_salary, 3) }}</td>
                        <td class="text-end">{{ number_format((float) $item->allowances_amount, 3) }}</td>
                        <td class="text-end">{{ number_format((float) $item->overtime_amount, 3) }}</td>
                        <td class="text-end">{{ number_format((float) $item->rewards_amount, 3) }}</td>
                        <td class="text-end">{{ number_format((float) $item->gross_salary, 3) }}</td>
                        <td class="text-end text-danger">{{ number_format((float) $item->total_deductions, 3) }}</td>
                        <td class="text-end fw-bold text-success">{{ number_format((float) $item->net_salary, 3) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="table-light fw-bold">
                <tr>
                    <td colspan="7">{{ $isAr ? 'الإجمالي' : 'Total' }} ({{ $items->count() }})</td>
                    <td class="text-end">{{ number_format($totBasic, 3) }}</td>
                    <td class="text-end">{{ number_format($totAllow, 3) }}</td>
                    <td class="text-end">{{ number_format($totOt, 3) }}</td>
                    <td class="text-end">{{ number_format($totRew, 3) }}</td>
                    <td class="text-end">{{ number_format($totGross, 3) }}</td>
                    <td class="text-end text-danger">{{ number_format($totDed, 3) }}</td>
                    <td class="text-end text-success">{{ number_format($totNet, 3) }}</td>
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
        $('#accDetailedTable').DataTable({
            pageLength: 25,
            order: [[0, 'asc']],
            language: {
                search: '',
                searchPlaceholder: "{{ __('Search...') }}",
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
