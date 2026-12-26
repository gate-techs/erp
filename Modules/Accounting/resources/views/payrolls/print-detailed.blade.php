@php
    $isAr = app()->getLocale() === 'ar';
    $dir = $isAr ? 'rtl' : 'ltr';
    $meta = $summary['itemMeta'];
    $sumBranches = $summary['branches'];
    $sumTotals = $summary['totals'];
    $totBasic = $totAllow = $totOt = $totRew = $totGross = $totDed = $totNet = 0.0;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $dir }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $isAr ? 'الكشف التفصيلي للرواتب' : 'Detailed Payroll Sheet' }} - {{ $payroll->payroll_number }}</title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 11px; color: #1f2937; margin: 0; padding: 14px; }
        .no-print { margin-bottom: 12px; display: flex; gap: 8px; justify-content: flex-end; }
        .btn { padding: 6px 14px; border: 1px solid #d1d5db; background: #fff; border-radius: 6px; cursor: pointer; font-size: 12px; text-decoration: none; color: #111827; }
        .btn-primary { background: #2563eb; color: #fff; border-color: #2563eb; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #1e3a8a; padding-bottom: 10px; margin-bottom: 14px; }
        .header h2 { margin: 0 0 4px 0; font-size: 18px; color: #1e3a8a; }
        .header .meta { font-size: 11px; color: #4b5563; }
        .summary-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-bottom: 14px; }
        .summary-box { border: 1px solid #e5e7eb; border-radius: 6px; padding: 8px 12px; background: #f9fafb; }
        .summary-box .label { font-size: 10px; color: #6b7280; }
        .summary-box .val { font-size: 15px; font-weight: 700; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        th, td { border: 1px solid #d1d5db; padding: 5px 6px; }
        th { background: #f3f4f6; font-weight: 700; text-align: center; }
        .num { text-align: right; font-variant-numeric: tabular-nums; direction: ltr; white-space: nowrap; }
        .center { text-align: center; }
        .mono { font-family: Consolas, monospace; direction: ltr; font-size: 10px; }
        tfoot td { background: #eef2ff; font-weight: 700; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 4px; font-size: 10px; font-weight: 600; }
        .badge-cash { background: #fef3c7; color: #92400e; }
        .badge-bank { background: #dbeafe; color: #1e40af; }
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
            <h2>{{ $isAr ? 'الكشف التفصيلي للرواتب' : 'Detailed Payroll Sheet' }}</h2>
            <div class="meta">
                {{ $payroll->title }} | {{ $isAr ? 'رقم المسير:' : 'Payroll #:' }} <strong>{{ $payroll->payroll_number }}</strong> | {{ $isAr ? 'الشهر:' : 'Month:' }} <strong>{{ $payroll->payroll_month }}</strong>
            </div>
        </div>
        <div class="meta" style="text-align: {{ $isAr ? 'left' : 'right' }};">
            <div>{{ $isAr ? 'تاريخ الطباعة:' : 'Printed:' }} {{ now()->format('Y-m-d H:i') }}</div>
            <div>{{ $isAr ? 'عدد الموظفين في الكشف:' : 'Employees:' }} <strong>{{ $items->count() }}</strong></div>
        </div>
    </div>

    <div class="summary-grid">
        <div class="summary-box">
            <div class="label">{{ $isAr ? 'إجمالي الكاش (Cash)' : 'Total Cash' }} ({{ $sumTotals['cash_count'] }} {{ $isAr ? 'موظف' : 'Emp' }})</div>
            <div class="val" style="color:#b45309;">{{ number_format((float) $sumTotals['cash_total'], 3) }}</div>
        </div>
        <div class="summary-box">
            <div class="label">{{ $isAr ? 'إجمالي البنك (Bank)' : 'Total Bank' }} ({{ $sumTotals['bank_count'] }} {{ $isAr ? 'موظف' : 'Emp' }})</div>
            <div class="val" style="color:#1d4ed8;">{{ number_format((float) $sumTotals['bank_total'], 3) }}</div>
        </div>
        <div class="summary-box">
            <div class="label">{{ $isAr ? 'الإجمالي الكلي للرواتب' : 'Grand Total Net' }} ({{ $sumTotals['total_count'] }} {{ $isAr ? 'موظف' : 'Emp' }})</div>
            <div class="val" style="color:#15803d;">{{ number_format((float) $sumTotals['total_net'], 3) }}</div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>{{ $isAr ? 'الفرع / الموقع' : 'Branch / Location' }}</th>
                <th>{{ $isAr ? 'عدد الكاش' : 'Cash #' }}</th>
                <th>{{ $isAr ? 'إجمالي الكاش' : 'Cash Total' }}</th>
                <th>{{ $isAr ? 'عدد البنك' : 'Bank #' }}</th>
                <th>{{ $isAr ? 'إجمالي البنك' : 'Bank Total' }}</th>
                <th>{{ $isAr ? 'إجمالي الموظفين' : 'Total #' }}</th>
                <th>{{ $isAr ? 'إجمالي الصافي' : 'Total Net' }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($sumBranches as $br)
                <tr>
                    <td><strong>{{ $br['label'] }}</strong></td>
                    <td class="center">{{ $br['cash_count'] }}</td>
                    <td class="num">{{ number_format((float) $br['cash_total'], 3) }}</td>
                    <td class="center">{{ $br['bank_count'] }}</td>
                    <td class="num">{{ number_format((float) $br['bank_total'], 3) }}</td>
                    <td class="center"><strong>{{ $br['total_count'] }}</strong></td>
                    <td class="num"><strong>{{ number_format((float) $br['total_net'], 3) }}</strong></td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td>{{ $isAr ? 'الإجمالي الكلي' : 'Grand Total' }}</td>
                <td class="center">{{ $sumTotals['cash_count'] }}</td>
                <td class="num">{{ number_format((float) $sumTotals['cash_total'], 3) }}</td>
                <td class="center">{{ $sumTotals['bank_count'] }}</td>
                <td class="num">{{ number_format((float) $sumTotals['bank_total'], 3) }}</td>
                <td class="center">{{ $sumTotals['total_count'] }}</td>
                <td class="num">{{ number_format((float) $sumTotals['total_net'], 3) }}</td>
            </tr>
        </tfoot>
    </table>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>{{ $isAr ? 'رقم الموظف' : 'Code' }}</th>
                <th>{{ $isAr ? 'اسم الموظف' : 'Employee Name' }}</th>
                <th>{{ $isAr ? 'الفرع / الموقع' : 'Branch' }}</th>
                <th>{{ $isAr ? 'الصرف' : 'Method' }}</th>
                <th>{{ $isAr ? 'البنك' : 'Bank' }}</th>
                <th>{{ $isAr ? 'الآيبان' : 'IBAN' }}</th>
                <th>{{ $isAr ? 'الأساسي' : 'Basic' }}</th>
                <th>{{ $isAr ? 'البدلات' : 'Allow.' }}</th>
                <th>{{ $isAr ? 'الإضافي' : 'OT' }}</th>
                <th>{{ $isAr ? 'المكافآت' : 'Rewards' }}</th>
                <th>{{ $isAr ? 'الإجمالي' : 'Gross' }}</th>
                <th>{{ $isAr ? 'الخصومات' : 'Ded.' }}</th>
                <th>{{ $isAr ? 'صافي الراتب' : 'Net Salary' }}</th>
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
                    <td class="center">{{ $idx + 1 }}</td>
                    <td class="center mono">{{ $m['employee_code'] }}</td>
                    <td>{{ $m['employee_name'] }}</td>
                    <td>{{ $m['location_label'] }}</td>
                    <td class="center">
                        <span class="badge {{ $m['is_cash'] ? 'badge-cash' : 'badge-bank' }}">
                            {{ $m['is_cash'] ? ($isAr ? 'كاش' : 'Cash') : ($isAr ? 'بنك' : 'Bank') }}
                        </span>
                    </td>
                    <td>{{ $item->bank_name ?: ($m['is_cash'] ? ($isAr ? 'كاش' : 'Cash') : '-') }}</td>
                    <td class="mono">{{ $m['iban'] }}</td>
                    <td class="num">{{ number_format((float) $item->basic_salary, 3) }}</td>
                    <td class="num">{{ number_format((float) $item->allowances_amount, 3) }}</td>
                    <td class="num">{{ number_format((float) $item->overtime_amount, 3) }}</td>
                    <td class="num">{{ number_format((float) $item->rewards_amount, 3) }}</td>
                    <td class="num">{{ number_format((float) $item->gross_salary, 3) }}</td>
                    <td class="num" style="color:#b91c1c;">{{ number_format((float) $item->total_deductions, 3) }}</td>
                    <td class="num" style="font-weight:700; color:#15803d;">{{ number_format((float) $item->net_salary, 3) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="7">{{ $isAr ? 'إجمالي الكشف' : 'Sheet Total' }} ({{ $items->count() }})</td>
                <td class="num">{{ number_format($totBasic, 3) }}</td>
                <td class="num">{{ number_format($totAllow, 3) }}</td>
                <td class="num">{{ number_format($totOt, 3) }}</td>
                <td class="num">{{ number_format($totRew, 3) }}</td>
                <td class="num">{{ number_format($totGross, 3) }}</td>
                <td class="num">{{ number_format($totDed, 3) }}</td>
                <td class="num">{{ number_format($totNet, 3) }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
