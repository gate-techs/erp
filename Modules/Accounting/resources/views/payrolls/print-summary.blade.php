@php
    $isAr = app()->getLocale() === 'ar';
    $dir = $isAr ? 'rtl' : 'ltr';
    $meta = $summary['itemMeta'];
    $sumTotals = $summary['totals'];
    $totNet = 0.0;
    $cashCount = 0; $cashTotal = 0.0;
    $bankCount = 0; $bankTotal = 0.0;
    foreach ($items as $it) {
        $m = $meta[$it->id];
        if ($m['is_cash']) { $cashCount++; $cashTotal += (float) $it->net_salary; }
        else { $bankCount++; $bankTotal += (float) $it->net_salary; }
    }
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $dir }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $isAr ? 'كشف إجمالي الرواتب' : 'Salaries Summary Sheet' }} - {{ $payroll->payroll_number }}</title>
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 12px; color: #1f2937; margin: 0; padding: 16px; }
        .no-print { margin-bottom: 12px; display: flex; gap: 8px; justify-content: flex-end; }
        .btn { padding: 6px 14px; border: 1px solid #d1d5db; background: #fff; border-radius: 6px; cursor: pointer; font-size: 12px; }
        .btn-primary { background: #2563eb; color: #fff; border-color: #2563eb; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #1e3a8a; padding-bottom: 10px; margin-bottom: 14px; }
        .header h2 { margin: 0 0 4px 0; font-size: 18px; color: #1e3a8a; }
        .header .meta { font-size: 11px; color: #4b5563; }
        .summary-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-bottom: 14px; }
        .summary-box { border: 1px solid #e5e7eb; border-radius: 6px; padding: 8px 12px; background: #f9fafb; }
        .summary-box .label { font-size: 10px; color: #6b7280; }
        .summary-box .val { font-size: 15px; font-weight: 700; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d1d5db; padding: 6px 8px; }
        th { background: #f3f4f6; font-weight: 700; text-align: center; }
        .num { text-align: right; font-variant-numeric: tabular-nums; direction: ltr; white-space: nowrap; }
        .center { text-align: center; }
        .mono { font-family: Consolas, monospace; direction: ltr; font-size: 11px; }
        tfoot td { background: #eef2ff; font-weight: 700; font-size: 13px; }
        @media print { .no-print { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print">
        <button class="btn btn-primary" onclick="window.print()">{{ $isAr ? 'طباعة' : 'Print' }}</button>
        <button class="btn" onclick="window.close()">{{ $isAr ? 'إغلاق' : 'Close' }}</button>
    </div>

    <div class="header">
        <div>
            <h2>{{ $isAr ? 'كشف إجمالي الرواتب' : 'Salaries Summary Sheet' }}</h2>
            <div class="meta">
                {{ $payroll->title }} | {{ $isAr ? 'رقم المسير:' : 'Payroll #:' }} <strong>{{ $payroll->payroll_number }}</strong> | {{ $isAr ? 'الشهر:' : 'Month:' }} <strong>{{ $payroll->payroll_month }}</strong>
            </div>
        </div>
        <div class="meta" style="text-align: {{ $isAr ? 'left' : 'right' }};">
            <div>{{ $isAr ? 'تاريخ الطباعة:' : 'Printed:' }} {{ now()->format('Y-m-d H:i') }}</div>
            <div>{{ $isAr ? 'عدد الموظفين:' : 'Employees:' }} <strong>{{ $items->count() }}</strong></div>
        </div>
    </div>

    <div class="summary-grid">
        <div class="summary-box">
            <div class="label">{{ $isAr ? 'إجمالي الكاش (Cash)' : 'Total Cash' }} ({{ $cashCount }})</div>
            <div class="val" style="color:#b45309;">{{ number_format($cashTotal, 3) }}</div>
        </div>
        <div class="summary-box">
            <div class="label">{{ $isAr ? 'إجمالي البنك (Bank)' : 'Total Bank' }} ({{ $bankCount }})</div>
            <div class="val" style="color:#1d4ed8;">{{ number_format($bankTotal, 3) }}</div>
        </div>
        <div class="summary-box">
            <div class="label">{{ $isAr ? 'الإجمالي الكلي' : 'Grand Total' }} ({{ $items->count() }})</div>
            <div class="val" style="color:#15803d;">{{ number_format($cashTotal + $bankTotal, 3) }}</div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 45px;">#</th>
                <th>{{ $isAr ? 'اسم الموظف' : 'Employee Name' }}</th>
                <th style="width: 130px;">{{ $isAr ? 'رقم التلفون' : 'Phone' }}</th>
                <th style="width: 240px;">{{ $isAr ? 'الآيبان' : 'IBAN' }}</th>
                <th style="width: 130px;">{{ $isAr ? 'صافي الراتب' : 'Net Salary' }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $idx => $item)
                @php
                    $m = $meta[$item->id];
                    $totNet += (float) $item->net_salary;
                @endphp
                <tr>
                    <td class="center">{{ $idx + 1 }}</td>
                    <td>{{ $m['employee_name'] }}</td>
                    <td class="center mono">{{ $m['employee_phone'] }}</td>
                    <td class="center mono">{{ $m['iban'] }}</td>
                    <td class="num" style="font-weight: 700;">{{ number_format((float) $item->net_salary, 3) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4">{{ $isAr ? 'الإجمالي الكلي لصافي الرواتب' : 'Grand Total Net Salaries' }} ({{ $items->count() }} {{ $isAr ? 'موظف' : 'Employees' }})</td>
                <td class="num" style="color:#15803d;">{{ number_format($totNet, 3) }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
