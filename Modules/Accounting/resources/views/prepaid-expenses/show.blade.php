@extends('layouts/contentNavbarLayout')

@section('title', $schedule->name . ' - ' . __('جدولة المصروفات المقدمة'))

@section('content')
@php
    $locale = app()->getLocale();
    $label = function ($m) use ($locale) {
        if (!$m) return '-';
        return '[' . $m->code . '] ' . ($m->translate($locale)?->name ?? $m->translate('ar')?->name ?? $m->code);
    };
    $statusBadge = [
        'active' => ['bg-label-primary', __('نشطة')],
        'completed' => ['bg-label-success', __('مكتملة')],
        'closed' => ['bg-label-secondary', __('مقفولة مبكراً')],
    ];
    [$cls, $txt] = $statusBadge[$schedule->status] ?? ['bg-label-secondary', $schedule->status];
    $dueCount = $schedule->lines->whereNull('journal_entry_id')->filter(fn ($l) => $l->period_date->lte(today()))->count();
@endphp

<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-calendar-check text-primary font-24"></i>
            <span>{{ $schedule->name }}</span>
            <span class="badge {{ $cls }} font-13">{{ $txt }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('accounting.dashboard') }}">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.prepaid-expenses.index', ['entity_id' => $schedule->entity_id]) }}">{{ __('جدولة المصروفات المقدمة') }}</a></li>
                <li class="breadcrumb-item active">{{ $schedule->name }}</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        @if($schedule->status === 'active' && $dueCount > 0)
            <form method="POST" action="{{ route('accounting.prepaid-expenses.post-due', $schedule->id) }}" class="m-0">
                @csrf
                <button class="btn btn-primary btn-sm"><i class="icon-base bx bx-check-double me-1"></i>{{ __('ترحيل المستحق') }} ({{ $dueCount }})</button>
            </form>
        @endif
        @if($schedule->status === 'active')
            <button type="button" class="btn btn-outline-warning btn-sm" data-bs-toggle="modal" data-bs-target="#closeModal">
                <i class="icon-base bx bx-lock me-1"></i>{{ __('إقفال مبكر') }}
            </button>
        @endif
        @if($schedule->lines->whereNotNull('journal_entry_id')->isEmpty())
            <form method="POST" action="{{ route('accounting.prepaid-expenses.destroy', $schedule->id) }}" class="m-0" onsubmit="return confirm('{{ __('Are you sure?') }}')">
                @csrf @method('DELETE')
                <button class="btn btn-outline-danger btn-sm"><i class="icon-base bx bx-trash me-1"></i>{{ __('Delete') }}</button>
            </form>
        @endif
    </div>
</div>

@foreach(['success' => 'alert-success', 'error' => 'alert-danger'] as $key => $c)
    @if(session($key))
        <div class="alert {{ $c }} mb-4">{{ session($key) }}</div>
    @endif
@endforeach
@if($errors->any())
    <div class="alert alert-danger mb-4"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<div class="row g-4 mb-4">
    @foreach([
        [__('الإجمالي'), $schedule->total_amount, 'text-heading'],
        [__('المُطفأ (مُرحّل)'), $schedule->postedAmount(), 'text-success'],
        [__('المتبقي'), $schedule->remainingAmount(), 'text-warning'],
    ] as [$t, $v, $c])
        <div class="col-md-4">
            <div class="card shadow-sm border-0"><div class="card-body">
                <div class="text-muted small">{{ $t }}</div>
                <div class="fs-4 fw-bold font-monospace {{ $c }}">{{ number_format((float) $v, 3) }}</div>
            </div></div>
        </div>
    @endforeach
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm border-0"><div class="card-body small">
            <dl class="mb-0">
                <dt>{{ __('الفترة') }}</dt><dd>{{ $schedule->start_date->format('Y-m-d') }} → {{ $schedule->end_date->format('Y-m-d') }} ({{ $schedule->months }} {{ __('شهر') }})</dd>
                <dt>{{ __('حساب المصروف (مدين)') }}</dt><dd>{{ $label($schedule->expenseAccount) }}</dd>
                <dt>{{ __('حساب المصروفات المقدمة (دائن)') }}</dt><dd>{{ $label($schedule->prepaidAccount) }}</dd>
                <dt>{{ __('دفتر اليومية') }}</dt><dd>{{ $label($schedule->journal) }}</dd>
                @if($schedule->costCenter)<dt>{{ __('مركز التكلفة') }}</dt><dd>{{ $label($schedule->costCenter) }}</dd>@endif
                @if($schedule->sourceEntry)
                    <dt>{{ __('قيد الدفع الأصلي') }}</dt>
                    <dd><a href="{{ route('accounting.journal-entries.show', $schedule->sourceEntry->id) }}">{{ $schedule->sourceEntry->entry_number }}</a></dd>
                @endif
                @if($schedule->closed_at)<dt>{{ __('تاريخ الإقفال') }}</dt><dd>{{ $schedule->closed_at->format('Y-m-d') }}</dd>@endif
                @if($schedule->notes)<dt>{{ __('ملاحظات') }}</dt><dd>{{ $schedule->notes }}</dd>@endif
            </dl>
        </div></div>
    </div>
    <div class="col-lg-8">
        <div class="card shadow-sm border-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>#</th><th>{{ __('تاريخ القيد') }}</th><th class="text-end">{{ __('المبلغ') }}</th><th>{{ __('القيد') }}</th></tr></thead>
                    <tbody>
                        @foreach($schedule->lines as $line)
                            <tr class="{{ !$line->journal_entry_id && $line->period_date->lte(today()) ? 'table-warning' : '' }}">
                                <td>{{ $line->seq }}</td>
                                <td>{{ $line->period_date->format('Y-m-d') }}</td>
                                <td class="text-end font-monospace">{{ number_format((float) $line->amount, 3) }}</td>
                                <td>
                                    @if($line->journalEntry)
                                        <a href="{{ route('accounting.journal-entries.show', $line->journalEntry->id) }}" class="badge bg-label-success">{{ $line->journalEntry->entry_number }}</a>
                                    @else
                                        <span class="badge bg-label-secondary">{{ __('لم يُرحّل') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr class="fw-bold"><td colspan="2">{{ __('الإجمالي') }}</td><td class="text-end font-monospace">{{ number_format((float) $schedule->lines->sum('amount'), 3) }}</td><td></td></tr></tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

@if($schedule->status === 'active')
<div class="modal fade" id="closeModal" tabindex="-1">
    <div class="modal-dialog"><div class="modal-content">
        <form method="POST" action="{{ route('accounting.prepaid-expenses.close', $schedule->id) }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title">{{ __('إقفال مبكر') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="small text-muted">{{ __('الأقساط المستحقة لحد التاريخ ده هتترحّل في شهورها، وباقي الرصيد هيتحمّل على المصروف في قيد واحد بتاريخ الإقفال.') }}</p>
                <label class="form-label">{{ __('تاريخ الإقفال') }}</label>
                <input type="date" name="close_date" class="form-control" value="{{ today()->toDateString() }}" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                <button class="btn btn-warning">{{ __('إقفال وترحيل الرصيد المتبقي') }}</button>
            </div>
        </form>
    </div></div>
</div>
@endif
@endsection
