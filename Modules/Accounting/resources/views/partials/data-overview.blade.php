@php
    $overviewRows = app(\Modules\Accounting\Services\DataOverviewService::class)->rows();
    $n = fn ($v, $d = 0) => $v === null ? '' : number_format($v, $d);
@endphp
<div class="card mt-4">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h5 class="mb-0"><i class="bx bx-data me-1"></i> إحصائية البيانات: الشيت مقابل النظام</h5>
        <small class="text-muted">الشيت = تصدير النظام القديم بتاريخ {{ \Modules\Accounting\Services\DataOverviewService::SHEET_DATE }}</small>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-bordered table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th rowspan="2" class="align-middle">القسم</th>
                    <th colspan="4" class="text-center">في الشيت</th>
                    <th colspan="3" class="text-center">في النظام</th>
                    <th rowspan="2" class="text-center align-middle">فرق الإجمالي</th>
                </tr>
                <tr>
                    <th class="text-end">عدد السطور</th>
                    <th class="text-end">منها معتمد</th>
                    <th class="text-end">الإجمالي (المعتمد)</th>
                    <th class="text-end">المتبقي</th>
                    <th class="text-end">عدد السطور</th>
                    <th class="text-end">الإجمالي</th>
                    <th class="text-end">المتبقي</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($overviewRows as $r)
                    <tr>
                        <td class="fw-semibold">{{ $r['label'] }}</td>
                        <td class="text-end">{{ $n($r['sheet_count']) }}</td>
                        <td class="text-end">{{ $n($r['sheet_approved']) }}</td>
                        <td class="text-end">{{ $n($r['sheet_total'], 3) }}</td>
                        <td class="text-end">{{ $n($r['sheet_remaining'], 3) }}</td>
                        <td class="text-end">{{ $n($r['sys_count']) }}</td>
                        <td class="text-end">{{ $n($r['sys_total'], 3) }}</td>
                        <td class="text-end">{{ $n($r['sys_remaining'], 3) }}</td>
                        <td class="text-end">
                            @if ($r['diff'] === null)
                            @elseif (abs($r['diff']) < 0.001)
                                <span class="badge bg-label-success">مطابق</span>
                            @else
                                <span class="text-danger fw-semibold">{{ number_format($r['diff'], 3) }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
