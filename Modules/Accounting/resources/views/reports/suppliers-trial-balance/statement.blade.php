@extends('layouts/contentNavbarLayout')

@section('title', __('كشف حساب مورد') . ' - ' . config('variables.templateName'))

@section('content')
@php
    $fmt = fn ($v) => $v > 0 ? number_format($v, 3) : '—';
    $bal = fn ($v) => number_format(abs($v), 3) . ' ' . ($v > 0 ? __('دائن') : ($v < 0 ? __('مدين') : ''));
@endphp

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('كشف حساب مورد') }}: [{{ $row['code'] }}] {{ $row['supplier'] }}</h4>
        <small class="text-muted">{{ __('من') }} {{ $filters['from_date'] }} {{ __('إلى') }} {{ $filters['to_date'] }}@if($filteredCostCenter) · {{ __('Cost Center') }}: {{ $filteredCostCenter->name }}@endif</small>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('accounting.reports.purchases-payables', ['supplier_id' => $row['supplier_id'], 'entity_id' => $filters['entity_id'], 'cost_center_id' => $filters['cost_center_id'], 'from_date' => $filters['from_date'], 'to_date' => $filters['to_date']]) }}" class="btn btn-label-secondary">
            {{ __('فواتير المورد') }}
        </a>
        <a href="{{ route('accounting.reports.suppliers-trial-balance', request()->except('supplier', 'search')) }}" class="btn btn-label-secondary">
            {{ __('رجوع لميزان الموردين') }}
        </a>
        <x-accounting::report-print-button route="accounting.reports.suppliers-trial-balance.statement.print" :parameters="['supplier' => $row['supplier_id']]" :templates="$printTemplates" />
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="card"><div class="card-body"><small class="text-muted">{{ __('الرصيد الافتتاحي') }}</small><h5 class="mb-0">{{ $bal($row['opening_net']) }}</h5></div></div></div>
    <div class="col-md-3"><div class="card"><div class="card-body"><small class="text-muted">{{ __('مدين الفترة') }}</small><h5 class="mb-0">{{ number_format($row['period_debit'], 3) }}</h5></div></div></div>
    <div class="col-md-3"><div class="card"><div class="card-body"><small class="text-muted">{{ __('دائن الفترة') }}</small><h5 class="mb-0">{{ number_format($row['period_credit'], 3) }}</h5></div></div></div>
    <div class="col-md-3"><div class="card"><div class="card-body"><small class="text-muted">{{ __('الرصيد الختامي') }}</small><h5 class="mb-0 fw-bold">{{ $bal($row['net_balance']) }}</h5></div></div></div>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-body py-3">
        <x-accounting::report-search />
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-header"><h5 class="mb-0">{{ __('الحركات') }} ({{ $row['entries_count'] }})</h5></div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" style="font-size: 12.5px;">
            <thead class="table-light">
                <tr>
                    <th>{{ __('التاريخ') }}</th>
                    <th>{{ __('رقم القيد') }}</th>
                    <th>{{ __('المرجع') }}</th>
                    <th>{{ __('البيان') }}</th>
                    <th class="text-end">{{ __('مدين') }}</th>
                    <th class="text-end">{{ __('دائن') }}</th>
                    <th class="text-end">{{ __('الرصيد') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr class="table-light">
                    <td colspan="6" class="fw-semibold">{{ __('رصيد افتتاحي') }}</td>
                    <td class="text-end fw-semibold">{{ $bal($row['opening_net']) }}</td>
                </tr>
                @forelse($row['lines'] as $line)
                    <tr>
                        <td class="text-nowrap">{{ $line['entry_date'] }}</td>
                        <td class="text-nowrap">
                            <a href="{{ route('accounting.journal-entries.show', $line['journal_entry_id']) }}" target="_blank">{{ $line['entry_number'] }}</a>
                        </td>
                        <td>{{ $line['reference'] ?: '—' }}</td>
                        <td>{{ $line['description'] ?: '—' }}</td>
                        <td class="text-end">{{ $fmt($line['debit']) }}</td>
                        <td class="text-end">{{ $fmt($line['credit']) }}</td>
                        <td class="text-end fw-semibold">{{ $bal($line['balance']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">{{ __('لا توجد حركات خلال الفترة') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot class="table-light fw-bold">
                <tr>
                    <td colspan="4">{{ __('الإجمالي') }}</td>
                    <td class="text-end">{{ number_format($row['period_debit'], 3) }}</td>
                    <td class="text-end">{{ number_format($row['period_credit'], 3) }}</td>
                    <td class="text-end">{{ $bal($row['net_balance']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endsection
