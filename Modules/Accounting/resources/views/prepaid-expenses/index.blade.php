@extends('layouts/contentNavbarLayout')

@section('title', __('جدولة المصروفات المقدمة') . ' - ' . config('variables.templateName'))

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
    $f = fn ($key, $default = null) => old($key, $prefill[$key] ?? $default);
@endphp

<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-calendar-check text-primary font-24"></i>
            <span>{{ __('جدولة المصروفات المقدمة') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.dashboard') }}">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('جدولة المصروفات المقدمة') }}</li>
            </ol>
        </nav>
    </div>

    @if($entities->count() > 1)
        <div style="min-width: 260px;">
            <form method="GET" action="{{ route('accounting.prepaid-expenses.index') }}" class="m-0">
                <select name="entity_id" class="form-select select2" onchange="this.form.submit()">
                    @foreach($entities as $entity)
                        <option value="{{ $entity->id }}" @selected($selectedEntity?->id === $entity->id)>
                            {{ $entity->translate($locale)?->name ?? $entity->translate('ar')?->name ?? $entity->code }}
                        </option>
                    @endforeach
                </select>
            </form>
        </div>
    @endif
</div>

@foreach(['success' => 'alert-success', 'error' => 'alert-danger'] as $key => $cls)
    @if(session($key))
        <div class="alert {{ $cls }} mb-4">{{ session($key) }}</div>
    @endif
@endforeach
@if($errors->any())
    <div class="alert alert-danger mb-4">
        <ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

@if(!$selectedEntity)
    <div class="alert alert-info">{{ __('Please create an accounting entity first.') }}</div>
@else
<div class="alert alert-info mb-4">
    {{ __('سجّل المبلغ المدفوع مقدماً، والسيستم يقسمه بالتساوي على شهور الفترة ويرحّل كل شهر لوحده في آخر الشهر: مدين حساب المصروف / دائن حساب المصروفات المقدمة. الشهور اللي فاتت بتترحّل فوراً عند الحفظ.') }}
</div>

<div class="row g-4">
    <div class="col-xl-5">
        <div class="card shadow-sm border-0">
            <div class="card-header border-bottom py-3">
                <h6 class="mb-0 fw-bold">{{ __('جدولة جديدة') }}</h6>
                @if(!empty($prefill['source_entry_number']))
                    <small class="text-muted">{{ __('من القيد') }} {{ $prefill['source_entry_number'] }}</small>
                @endif
            </div>
            <div class="card-body pt-3">
                <form method="POST" action="{{ route('accounting.prepaid-expenses.store', $selectedEntity->id) }}" id="prepaidForm">
                    @csrf
                    <input type="hidden" name="source_journal_entry_id" value="{{ $f('source_journal_entry_id') }}">

                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('الاسم / الوصف') }} *</label>
                        <input type="text" name="name" class="form-control" value="{{ $f('name') }}" placeholder="{{ __('مثال: إيجار مقدم سنة 2026/2027') }}" required>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('المبلغ الإجمالي') }} *</label>
                            <input type="number" step="0.001" min="0.001" name="total_amount" id="pp_total" class="form-control text-end" value="{{ $f('total_amount') }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('دفتر اليومية') }} *</label>
                            <select name="journal_id" class="form-select select2" required>
                                <option value="">{{ __('Select Journal') }}</option>
                                @foreach($journals as $j)
                                    <option value="{{ $j->id }}" @selected((string) $f('journal_id') === (string) $j->id)>{{ $label($j) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('من تاريخ') }} *</label>
                            <input type="date" name="start_date" id="pp_start" class="form-control" value="{{ $f('start_date') }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('إلى تاريخ') }} *</label>
                            <input type="date" name="end_date" id="pp_end" class="form-control" value="{{ $f('end_date') }}" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold d-block">{{ __('تاريخ ترحيل القسط') }}</label>
                            @php $timing = old('posting_timing', 'start'); @endphp
                            <div class="d-flex flex-wrap gap-3">
                                <div class="form-check">
                                    <input class="form-check-input pp-timing" type="radio" name="posting_timing" id="pp_timing_start" value="start" @checked($timing !== 'end')>
                                    <label class="form-check-label" for="pp_timing_start">{{ __('بداية الفترة (نفس يوم البداية كل شهر)') }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input pp-timing" type="radio" name="posting_timing" id="pp_timing_end" value="end" @checked($timing === 'end')>
                                    <label class="form-check-label" for="pp_timing_end">{{ __('آخر الشهر') }}</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold d-flex align-items-center gap-2">
                            <span>{{ __('حساب المصروف') }} *</span>
                            <span class="badge bg-label-success">{{ __('مدين') }}</span>
                        </label>
                        <select name="expense_account_id" id="pp_expense" class="form-select select2" required>
                            <option value="">{{ __('Select Account') }}</option>
                            @foreach($accounts as $a)
                                <option value="{{ $a->id }}" @selected((string) $f('expense_account_id') === (string) $a->id)>{{ $label($a) }}</option>
                            @endforeach
                        </select>
                        <small class="text-muted">{{ __('حساب المصروف الفعلي اللي هيظهر في قائمة الدخل كل شهر (مثال: مصروف إيجار، أتعاب محاماة).') }}</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold d-flex align-items-center gap-2">
                            <span>{{ __('حساب المصروفات المقدمة (الأصل)') }} *</span>
                            <span class="badge bg-label-danger">{{ __('دائن') }}</span>
                        </label>
                        <select name="prepaid_account_id" id="pp_prepaid" class="form-select select2" required>
                            <option value="">{{ __('Select Account') }}</option>
                            @foreach($accounts as $a)
                                <option value="{{ $a->id }}" @selected((string) $f('prepaid_account_id') === (string) $a->id)>{{ $label($a) }}</option>
                            @endforeach
                        </select>
                        <small class="text-muted">{{ __('حساب الأصل اللي اتسجل فيه المبلغ وقت الدفع (مثال: مصروفات مدفوعة مقدماً) — رصيده بيقل كل شهر.') }}</small>
                    </div>

                    <div class="border rounded p-2 mb-3" id="pp_entry_preview">
                        <div class="fw-semibold mb-2 small">{{ __('شكل القيد اللي هيترحّل كل شهر') }}</div>
                        <table class="table table-sm table-bordered mb-0 small">
                            <thead>
                                <tr>
                                    <th>{{ __('الحساب') }}</th>
                                    <th class="text-end" style="width:110px">{{ __('مدين') }}</th>
                                    <th class="text-end" style="width:110px">{{ __('دائن') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="fw-semibold"><span class="text-muted">{{ __('من حـ/') }}</span> <span id="pp_dr_name">—</span></td>
                                    <td class="text-end font-monospace text-success" id="pp_dr_amt">—</td>
                                    <td class="text-end"></td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold ps-4"><span class="text-muted">{{ __('إلى حـ/') }}</span> <span id="pp_cr_name">—</span></td>
                                    <td class="text-end"></td>
                                    <td class="text-end font-monospace text-danger" id="pp_cr_amt">—</td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="small text-danger mt-2 d-none" id="pp_same_warn">
                            <i class="icon-base bx bx-error-circle"></i>
                            {{ __('حساب المصروف لازم يكون مختلف عن حساب المصروفات المقدمة.') }}
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('مركز التكلفة') }}</label>
                        <select name="cost_center_id" class="form-select select2">
                            <option value="">{{ __('No Cost Center') }}</option>
                            @foreach($costCenters as $cc)
                                <option value="{{ $cc->id }}" @selected((string) $f('cost_center_id') === (string) $cc->id)>{{ $label($cc) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('ملاحظات') }}</label>
                        <textarea name="notes" rows="2" class="form-control">{{ $f('notes') }}</textarea>
                    </div>

                    <div class="border rounded p-2 mb-3 bg-lighter">
                        <div class="fw-semibold mb-2 small">{{ __('معاينة الأقساط') }} <span id="pp_summary" class="text-muted"></span></div>
                        <div style="max-height: 260px; overflow:auto;">
                            <table class="table table-sm mb-0">
                                <thead><tr><th>#</th><th>{{ __('تاريخ القيد') }}</th><th class="text-end">{{ __('المبلغ') }}</th></tr></thead>
                                <tbody id="pp_preview"><tr><td colspan="3" class="text-muted text-center">—</td></tr></tbody>
                            </table>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">
                        <i class="icon-base bx bx-save me-1"></i>{{ __('حفظ الجدولة وترحيل المستحق') }}
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-xl-7">
        <div class="card shadow-sm border-0">
            <div class="card-header border-bottom py-3"><h6 class="mb-0 fw-bold">{{ __('الجدولات') }}</h6></div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>{{ __('الاسم') }}</th>
                            <th>{{ __('الفترة') }}</th>
                            <th class="text-end">{{ __('الإجمالي') }}</th>
                            <th class="text-end">{{ __('المُطفأ') }}</th>
                            <th class="text-end">{{ __('المتبقي') }}</th>
                            <th>{{ __('الحالة') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($schedules as $s)
                            @php [$cls, $txt] = $statusBadge[$s->status] ?? ['bg-label-secondary', $s->status]; @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('accounting.prepaid-expenses.show', $s->id) }}" class="fw-semibold">{{ $s->name }}</a>
                                    <div class="small text-muted">{{ $label($s->expenseAccount) }}</div>
                                </td>
                                <td class="small text-nowrap">{{ $s->start_date->format('Y-m-d') }}<br>{{ $s->end_date->format('Y-m-d') }}</td>
                                <td class="text-end font-monospace">{{ number_format((float) $s->total_amount, 3) }}</td>
                                <td class="text-end font-monospace text-success">{{ number_format($s->postedAmount(), 3) }}</td>
                                <td class="text-end font-monospace">{{ number_format($s->remainingAmount(), 3) }}</td>
                                <td>
                                    <span class="badge {{ $cls }}">{{ $txt }}</span>
                                    <div class="small text-muted">{{ $s->lines->whereNotNull('journal_entry_id')->count() }}/{{ $s->months }}</div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">{{ __('لا توجد جدولات بعد.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endif
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    if ($ && $.fn.select2) {
        $('#prepaidForm .select2').select2({ theme: 'bootstrap-5', width: '100%', dir: $('html').attr('dir') === 'rtl' ? 'rtl' : 'ltr' });
    }

    // Same rule as PrepaidExpenseService::buildInstallments
    const timing = () => document.querySelector('.pp-timing:checked')?.value === 'end' ? 'end' : 'start';

    // Same day N months later, clamped to the month's last day (like Carbon addMonthsNoOverflow)
    function addMonthsNoOverflow(date, n) {
        const y = date.getFullYear(), m = date.getMonth() + n;
        const lastDay = new Date(y, m + 1, 0).getDate();
        return new Date(y, m, Math.min(date.getDate(), lastDay));
    }

    function build(total, start, end) {
        const t = timing();
        let months;
        if (t === 'end') {
            months = (end.getFullYear() - start.getFullYear()) * 12 + (end.getMonth() - start.getMonth()) + 1;
        } else {
            months = 0;
            while (addMonthsNoOverflow(start, months) <= end) months++;
            months = Math.max(1, months);
        }
        if (!(total > 0) || months < 1) return [];
        const base = Math.round(total / months * 1000) / 1000;
        const rows = [];
        let allocated = 0;
        for (let i = 1; i <= months; i++) {
            let d = t === 'end'
                ? new Date(start.getFullYear(), start.getMonth() + i, 0) // month end
                : addMonthsNoOverflow(start, i - 1);                      // same day as start
            if (d > end) d = end;
            const amount = i < months ? base : Math.round((total - allocated) * 1000) / 1000;
            allocated = Math.round((allocated + amount) * 1000) / 1000;
            rows.push({ seq: i, date: d, amount });
        }
        return rows;
    }

    const fmt = n => Number(n).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
    const ymd = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const parse = v => { if (!v) return null; const [y, m, d] = v.split('-').map(Number); return new Date(y, m - 1, d); };

    function render() {
        const total = parseFloat(document.getElementById('pp_total')?.value);
        const start = parse(document.getElementById('pp_start')?.value);
        const end = parse(document.getElementById('pp_end')?.value);
        const body = document.getElementById('pp_preview');
        if (!body) return;
        const rows = start && end && end >= start ? build(total, start, end) : [];
        const today = new Date(); today.setHours(0, 0, 0, 0);
        body.innerHTML = rows.length
            ? rows.map(r => `<tr class="${r.date <= today ? 'table-warning' : ''}"><td>${r.seq}</td><td>${ymd(r.date)}</td><td class="text-end font-monospace">${fmt(r.amount)}</td></tr>`).join('')
            : '<tr><td colspan="3" class="text-muted text-center">—</td></tr>';
        const due = rows.filter(r => r.date <= today).length;
        document.getElementById('pp_summary').textContent = rows.length
            ? `(${rows.length} {{ __('قسط') }}${due ? ` — ${due} {{ __('هيترحّلوا فوراً') }}` : ''})` : '';
    }

    ['pp_total', 'pp_start', 'pp_end'].forEach(id => document.getElementById(id)?.addEventListener('input', render));
    document.querySelectorAll('.pp-timing').forEach(r => r.addEventListener('change', render));
    render();

    // Monthly entry preview: Dr expense / Cr prepaid
    function renderEntry() {
        const exp = $('#pp_expense'), pre = $('#pp_prepaid');
        const expText = exp.val() ? exp.find('option:selected').text().trim() : '—';
        const preText = pre.val() ? pre.find('option:selected').text().trim() : '—';
        $('#pp_dr_name').text(expText);
        $('#pp_cr_name').text(preText);

        const total = parseFloat(document.getElementById('pp_total')?.value);
        const start = parse(document.getElementById('pp_start')?.value);
        const end = parse(document.getElementById('pp_end')?.value);
        const rows = start && end && end >= start ? build(total, start, end) : [];
        const amt = rows.length ? fmt(rows[0].amount) : '—';
        $('#pp_dr_amt, #pp_cr_amt').text(amt);

        const same = exp.val() && exp.val() === pre.val();
        $('#pp_same_warn').toggleClass('d-none', !same);
        return !same;
    }
    $('#pp_expense, #pp_prepaid').on('change', renderEntry);
    ['pp_total', 'pp_start', 'pp_end'].forEach(id => document.getElementById(id)?.addEventListener('input', renderEntry));
    renderEntry();

    $('#prepaidForm').on('submit', function (e) {
        if (!renderEntry()) {
            e.preventDefault();
            document.getElementById('pp_entry_preview')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });
});
</script>
@endsection
