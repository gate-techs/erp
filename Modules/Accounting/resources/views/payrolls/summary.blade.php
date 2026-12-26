@extends('layouts/contentNavbarLayout')

@php
    $isAr = app()->getLocale() === 'ar';
    $sumBranches = $summary['branches'];
    $meta = $summary['itemMeta'];
    $qs = array_filter([
        'location' => $filters['location'] !== 'all' ? $filters['location'] : null,
        'payment_method' => $filters['payment_method'] !== 'all' ? $filters['payment_method'] : null,
    ]);
    $totNet = 0.0;
    $cashCount = 0; $cashTotal = 0.0;
    $bankCount = 0; $bankTotal = 0.0;
    foreach ($items as $it) {
        $m = $meta[$it->id];
        if ($m['is_cash']) { $cashCount++; $cashTotal += (float) $it->net_salary; }
        else { $bankCount++; $bankTotal += (float) $it->net_salary; }
    }
@endphp

@section('title', ($isAr ? 'كشف إجمالي الرواتب' : 'Salaries Summary Sheet') . ' - ' . $payroll->payroll_number)

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-spreadsheet text-success font-24"></i>
            <span>{{ $isAr ? 'كشف إجمالي الرواتب' : 'Salaries Summary Sheet' }}</span>
            <span class="badge bg-label-secondary fs-6">{{ $payroll->payroll_number }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('accounting.payrolls.index') }}">{{ __('Accounting Payrolls') }}</a></li>
                <li class="breadcrumb-item active">{{ $isAr ? 'كشف إجمالي الرواتب' : 'Salaries Summary' }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('accounting.payrolls.print-summary', array_merge(['id' => $payroll->id], $qs)) }}" target="_blank" class="btn btn-primary">
            <i class="bx bx-printer me-1"></i>{{ $isAr ? 'طباعة' : 'Print' }}
        </a>
        <a href="{{ route('accounting.payrolls.export-summary', array_merge(['id' => $payroll->id], $qs)) }}" class="btn btn-success">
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
        <form method="GET" action="{{ route('accounting.payrolls.summary', $payroll->id) }}" class="row g-2 align-items-end">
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
                <a href="{{ route('accounting.payrolls.summary', $payroll->id) }}" class="btn btn-sm btn-outline-secondary w-100">{{ $isAr ? 'إعادة ضبط' : 'Reset' }}</a>
            </div>
        </form>
    </div>
</div>

<!-- Quick Totals -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                <span class="text-muted small">{{ $isAr ? 'كاش' : 'Cash' }} ({{ $cashCount }})</span>
                <strong class="text-warning">{{ number_format($cashTotal, 3) }}</strong>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                <span class="text-muted small">{{ $isAr ? 'بنك' : 'Bank' }} ({{ $bankCount }})</span>
                <strong class="text-primary">{{ number_format($bankTotal, 3) }}</strong>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                <span class="text-muted small">{{ $isAr ? 'الإجمالي' : 'Total' }} ({{ $items->count() }})</span>
                <strong class="text-success">{{ number_format($cashTotal + $bankTotal, 3) }}</strong>
            </div>
        </div>
    </div>
</div>

<!-- Summary DataTable: اسم الموظف - رقمه - الآيبان - صافي الراتب -->
<div class="card shadow-sm border-0">
    <div class="card-datatable table-responsive">
        <table id="accSummaryTable" class="table table-hover border-top w-100 text-nowrap">
            <thead>
                <tr>
                    <th class="text-center" style="width:60px">#</th>
                    <th>{{ $isAr ? 'اسم الموظف' : 'Employee Name' }}</th>
                    <th class="text-center">{{ $isAr ? 'رقم التلفون' : 'Phone' }}</th>
                    <th class="text-center">{{ $isAr ? 'الآيبان' : 'IBAN' }}</th>
                    <th class="text-end">{{ $isAr ? 'صافي الراتب' : 'Net Salary' }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $idx => $item)
                    @php
                        $m = $meta[$item->id];
                        $totNet += (float) $item->net_salary;
                    @endphp
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td class="fw-semibold">{{ $m['employee_name'] }}</td>
                        <td class="text-center font-monospace" dir="ltr">{{ $m['employee_phone'] }}</td>
                        <td class="text-center font-monospace" dir="ltr">
                            @if($m['is_cash'])
                                <span class="badge bg-label-warning">CASH</span>
                            @else
                                {{ $m['iban'] }}
                            @endif
                        </td>
                        <td class="text-end fw-bold text-success">{{ number_format((float) $item->net_salary, 3) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="table-light fw-bold">
                <tr>
                    <td colspan="4">{{ $isAr ? 'الإجمالي الكلي لصافي الرواتب' : 'Grand Total Net Salaries' }} ({{ $items->count() }})</td>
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
        $('#accSummaryTable').DataTable({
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
