@php($overviewRows = app(\Modules\Accounting\Services\DataOverviewService::class)->rows())
<div class="card mt-4">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h5 class="mb-0"><i class="bx bx-data me-1"></i> إحصائية البيانات</h5>
        <small class="text-muted">عدد السطور والإجماليات لكل قسم</small>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead>
                <tr style="background:#4a235a">
                    <th class="text-white">القسم</th>
                    <th class="text-white text-end">عدد السطور</th>
                    <th class="text-white text-end">منها معتمد / مرحّل</th>
                    <th class="text-white text-end">الإجمالي</th>
                    <th class="text-white text-end">المتبقي</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($overviewRows as $r)
                    <tr>
                        <td class="fw-semibold">{{ $r['label'] }}</td>
                        <td class="text-end">{{ number_format($r['count']) }}</td>
                        <td class="text-end">{{ $r['approved'] === null ? '' : number_format($r['approved']) }}</td>
                        <td class="text-end">{{ $r['total'] === null ? '' : number_format($r['total'], 3) }}</td>
                        <td class="text-end">
                            @if ($r['remaining'] !== null)
                                {{ number_format($r['remaining'], 3) }}
                                @if ($r['remaining_note'])<small class="text-muted d-block">{{ $r['remaining_note'] }}</small>@endif
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
