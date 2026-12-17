@extends('layouts/contentNavbarLayout')

@section('title', __('Deferred Revenue Settings') . ' - ' . config('variables.templateName'))

@section('content')
@php
    $locale = app()->getLocale();
    $accountLabel = function ($acc) use ($locale) {
        if (!$acc) return '-';
        $name = $acc->translate($locale)?->name ?? $acc->translate('ar')?->name ?? $acc->code;
        return $acc->code . ' — ' . $name;
    };
    $monthNames = [
        1 => __('January'), 2 => __('February'), 3 => __('March'), 4 => __('April'),
        5 => __('May'), 6 => __('June'), 7 => __('July'), 8 => __('August'),
        9 => __('September'), 10 => __('October'), 11 => __('November'), 12 => __('December'),
    ];
    $currency = $selectedEntity?->currency ?? 'KWD';
    $cardAccents = ['primary', 'info', 'success', 'warning'];
@endphp

<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-slider-alt text-primary font-24"></i>
            <span>{{ __('Deferred Revenue Settings') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.dashboard') }}">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Deferred Revenue Settings') }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap">
        @if($entities->count() > 1)
            <div style="min-width: 240px;">
                <form method="GET" action="{{ route('accounting.deferred-revenues.index') }}" id="entityFilterForm" class="m-0">
                    <select name="entity_id" id="header_entity_id" class="form-select select2" data-control="select2">
                        @foreach($entities as $entity)
                            <option value="{{ $entity->id }}" @selected($selectedEntity?->id === $entity->id)>
                                {{ $entity->translate($locale)?->name ?? $entity->translate('ar')?->name ?? $entity->code }} ({{ $entity->code }})
                            </option>
                        @endforeach
                    </select>
                </form>
            </div>
        @endif

        @if($selectedEntity)
            @can('accounting.deferred-revenues.create')
                <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#addRuleModal">
                    <i class="icon-base bx bx-plus me-1"></i>
                    {{ __('Add Recognition Rule') }}
                </button>
            @endcan
        @endif
    </div>
</div>

<!-- Alerts -->
@if(session('success'))
    <div class="alert alert-success alert-dismissible d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-check-circle me-2 font-20"></i>
        <div>{{ session('success') }}</div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(isset($errors) && $errors->any())
    <div class="alert alert-danger alert-dismissible d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-error-circle me-2 font-20"></i>
        <div>
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(!$selectedEntity)
    <div class="alert alert-info">{{ __('Please create an accounting entity first.') }}</div>
@else
    <!-- Automatic Scheduler Info Banner -->
    <div class="alert alert-primary d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4 border-0 shadow-xs">
        <div class="d-flex align-items-center gap-2">
            <i class="icon-base bx bx-time-five fs-4"></i>
            <div>
                <div class="fw-semibold">{{ __('Automatic Scheduled Conversion (Cron Job)') }}</div>
                <small>{{ __('The system checks daily at 01:00 AM and automatically converts deferred revenue balances to actual revenue on the configured date for each card below.') }}</small>
            </div>
        </div>
        @if($stats['next_recognition_date'])
            <span class="badge bg-primary px-3 py-2 flex-shrink-0">
                <i class="icon-base bx bx-calendar-event me-1"></i>
                {{ __('Next Scheduled Conversion') }}: {{ $stats['next_recognition_date'] }}
            </span>
        @endif
    </div>

    <!-- Settings Cards Grid -->
    <div class="row g-4 mb-4">
        @forelse($rules as $index => $rule)
            @php
                $accent = $cardAccents[$index % count($cardAccents)];
                $isMonthly = $rule->recognition_method->value === 'monthly';
            @endphp
            <div class="col-12">
                <div class="card shadow-sm border-0 {{ !$rule->is_active ? 'opacity-75' : '' }}">
                    <form method="POST" action="{{ route('accounting.deferred-revenues.update', $rule->id) }}" class="h-100 d-flex flex-column">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="name" value="{{ $rule->name }}">

                        <!-- Card Header -->
                        <div class="card-header border-bottom py-3 d-flex align-items-center justify-content-between gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <span class="avatar avatar-sm">
                                    <span class="avatar-initial rounded bg-label-{{ $accent }}">
                                        <i class="icon-base bx bx-transfer-alt"></i>
                                    </span>
                                </span>
                                <div>
                                    <h6 class="mb-0 fw-bold">{{ $rule->name }}</h6>
                                    <small class="text-muted">
                                        {{ __('Current Deferred Balance') }}:
                                        <strong class="{{ $rule->live_deferred_balance > 0 ? 'text-warning' : 'text-muted' }}">
                                            {{ number_format($rule->live_deferred_balance, 3) }} {{ $currency }}
                                        </strong>
                                    </small>
                                </div>
                            </div>

                            <div class="form-check form-switch m-0">
                                <input class="form-check-input"
                                       type="checkbox"
                                       name="is_active"
                                       id="is_active_{{ $rule->id }}"
                                       value="1"
                                       @checked($rule->is_active)>
                                <label class="form-check-label small fw-semibold" for="is_active_{{ $rule->id }}">
                                    {{ $rule->is_active ? __('Active') : __('Inactive') }}
                                </label>
                            </div>
                        </div>

                        <!-- Card Body -->
                        <div class="card-body p-4 flex-grow-1">
                            <div class="row g-3">
                                <!-- Accounts Mapping -->
                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-heading mb-1">
                                        {{ __('Deferred Account (From)') }}
                                    </label>
                                    <select name="deferred_account_id" class="form-select form-select-sm select2" data-control="select2" required>
                                        @foreach($liabilityAccounts as $acc)
                                            <option value="{{ $acc->id }}" @selected($rule->deferred_account_id === $acc->id)>
                                                {{ $accountLabel($acc) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-heading mb-1">
                                        {{ __('Actual Revenue Account (To)') }}
                                    </label>
                                    <select name="revenue_account_id" class="form-select form-select-sm select2" data-control="select2" required>
                                        @foreach($incomeAccounts as $acc)
                                            <option value="{{ $acc->id }}" @selected($rule->revenue_account_id === $acc->id)>
                                                {{ $accountLabel($acc) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Conversion Date (Day & Month) -->
                                <div class="col-6 col-md-3">
                                    <label class="form-label fw-semibold small text-heading mb-1">
                                        {{ __('Conversion Day') }}
                                    </label>
                                    <input type="number"
                                           name="recognition_day"
                                           class="form-control form-control-sm"
                                           min="1" max="31"
                                           value="{{ $rule->recognition_day }}"
                                           required>
                                </div>

                                <div class="col-6 col-md-5">
                                    <label class="form-label fw-semibold small text-heading mb-1">
                                        {{ __('Conversion Month') }}
                                    </label>
                                    <select name="recognition_month" class="form-select form-select-sm select2" data-control="select2" required>
                                        @foreach($monthNames as $mNum => $mLabel)
                                            <option value="{{ $mNum }}" @selected((int)$rule->recognition_month === $mNum)>
                                                {{ sprintf('%02d', $mNum) }} — {{ $mLabel }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Next Scheduled Date Readout -->
                                <div class="col-12 col-md-4">
                                    <label class="form-label fw-semibold small text-muted mb-1">
                                        {{ __('Next Scheduled Conversion') }}
                                    </label>
                                    <div class="form-control form-control-sm bg-light text-center fw-semibold text-primary">
                                        {{ $rule->next_recognition_date?->format('Y-m-d') ?? '—' }}
                                    </div>
                                </div>

                                <!-- Conversion Method (Lump Sum vs Monthly) -->
                                <div class="col-12 col-md-7">
                                    <label class="form-label fw-semibold small text-heading mb-1">
                                        {{ __('Conversion Method') }}
                                    </label>
                                    <select name="recognition_method"
                                            class="form-select form-select-sm select2 js-card-method"
                                            data-control="select2"
                                            data-hide-search="true"
                                            data-target="#months_col_{{ $rule->id }}"
                                            required>
                                        @foreach(\Modules\Accounting\Enums\RecognitionMethod::cases() as $method)
                                            <option value="{{ $method->value }}" @selected($rule->recognition_method === $method)>
                                                {{ $method->label() }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12 col-md-5 {{ $isMonthly ? '' : 'd-none' }}" id="months_col_{{ $rule->id }}">
                                    <label class="form-label fw-semibold small text-heading mb-1">
                                        {{ __('Number of Months') }}
                                    </label>
                                    <div class="input-group input-group-sm">
                                        <input type="number"
                                               name="installment_months"
                                               class="form-control"
                                               min="2" max="60"
                                               value="{{ $isMonthly ? $rule->installment_months : 9 }}">
                                        <span class="input-group-text">{{ __('Months') }}</span>
                                    </div>
                                </div>

                                <!-- Execution Mode & Journal -->
                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-heading mb-1">
                                        {{ __('Execution Mode') }}
                                    </label>
                                    <select name="execution_mode" class="form-select form-select-sm select2" data-control="select2" data-hide-search="true" required>
                                        @foreach(\Modules\Accounting\Enums\RecognitionExecutionMode::cases() as $mode)
                                            <option value="{{ $mode->value }}" @selected($rule->execution_mode === $mode)>
                                                {{ $mode->label() }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small text-heading mb-1">
                                        {{ __('Journal') }}
                                    </label>
                                    <select name="journal_id" class="form-select form-select-sm select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('Default General Journal') }}">
                                        <option value="">{{ __('Default General Journal') }}</option>
                                        @foreach($journals as $journal)
                                            <option value="{{ $journal->id }}" @selected($rule->journal_id === $journal->id)>
                                                {{ $journal->code }} — {{ $journal->translate($locale)?->name ?? $journal->translate('ar')?->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Card Footer -->
                        <div class="card-footer bg-transparent border-top py-3 d-flex align-items-center justify-content-between">
                            <small class="text-muted">
                                @if($rule->last_recognized_at)
                                    {{ __('Last Run') }}: {{ $rule->last_recognized_at->format('Y-m-d') }}
                                @else
                                    {{ __('Scheduled') }}: {{ sprintf('%02d / %02d', $rule->recognition_day, $rule->recognition_month) }}
                                @endif
                            </small>

                            @can('accounting.deferred-revenues.edit')
                                <button type="submit" class="btn btn-primary btn-sm px-4">
                                    <i class="icon-base bx bx-save me-1"></i>
                                    {{ __('Save Settings') }}
                                </button>
                            @endcan
                        </div>
                    </form>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card shadow-sm border-0">
                    <div class="card-body text-center py-5 text-muted">
                        <i class="icon-base bx bx-slider-alt fs-1 d-block mb-2 opacity-50"></i>
                        <p class="mb-3">{{ __('No deferred revenue recognition rules configured yet.') }}</p>
                        @can('accounting.deferred-revenues.create')
                            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addRuleModal">
                                <i class="icon-base bx bx-plus me-1"></i>
                                {{ __('Add Recognition Rule') }}
                            </button>
                        @endcan
                    </div>
                </div>
            </div>
        @endforelse
    </div>

    <!-- Scheduled Conversion Log (Read-Only) -->
    @if($runs->isNotEmpty())
        <div class="card shadow-sm border-0">
            <div class="card-header border-bottom py-3">
                <h6 class="card-title mb-0 fw-bold d-flex align-items-center gap-2">
                    <i class="icon-base bx bx-history text-primary"></i>
                    <span>{{ __('Conversion History') }}</span>
                </h6>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>{{ __('Date') }}</th>
                            <th>{{ __('Rule') }}</th>
                            <th class="text-center">{{ __('Period') }}</th>
                            <th class="text-center">{{ __('Installment') }}</th>
                            <th class="text-end">{{ __('Recognized Amount') }}</th>
                            <th class="text-center">{{ __('Status') }}</th>
                            <th class="text-center">{{ __('Journal Entry') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($runs as $run)
                            <tr>
                                <td>{{ $run->recognition_date?->format('Y-m-d') }}</td>
                                <td class="fw-semibold">{{ $run->rule?->name ?? '-' }}</td>
                                <td class="text-center"><span class="badge bg-label-secondary font-monospace">{{ $run->period_key }}</span></td>
                                <td class="text-center">{{ $run->installment_index }} / {{ $run->total_installments }}</td>
                                <td class="text-end fw-bold text-success">{{ number_format((float) $run->recognized_amount, 3) }} {{ $currency }}</td>
                                <td class="text-center">
                                    @php
                                        $statusBadge = match($run->status) {
                                            'posted' => 'bg-label-success',
                                            'draft' => 'bg-label-warning',
                                            'failed' => 'bg-label-danger',
                                            default => 'bg-label-secondary',
                                        };
                                    @endphp
                                    <span class="badge {{ $statusBadge }}">{{ __(ucfirst($run->status)) }}</span>
                                </td>
                                <td class="text-center">
                                    @if($run->journal_entry_id)
                                        <a href="{{ route('accounting.journal-entries.show', $run->journal_entry_id) }}" class="btn btn-xs btn-outline-primary">
                                            <i class="icon-base bx bx-link-external me-1"></i>
                                            {{ $run->journalEntry?->entry_number ?? ('#' . $run->journal_entry_id) }}
                                        </a>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- Add Rule Modal -->
    @can('accounting.deferred-revenues.create')
        <div class="modal fade" id="addRuleModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" action="{{ route('accounting.deferred-revenues.store') }}">
                        @csrf
                        <input type="hidden" name="entity_id" value="{{ $selectedEntity->id }}">

                        <div class="modal-header border-bottom">
                            <h5 class="modal-title fw-bold">{{ __('Add Recognition Rule') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label fw-semibold">{{ __('Rule Name') }} <span class="text-danger">*</span></label>
                                    <input type="text" name="name" class="form-control" required placeholder="{{ __('e.g. Tuition Deferred Revenue Recognition') }}">
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold">{{ __('Deferred Account (From)') }} <span class="text-danger">*</span></label>
                                    <select name="deferred_account_id" class="form-select" required>
                                        <option value="">{{ __('Select Liability Account') }}</option>
                                        @foreach($liabilityAccounts as $acc)
                                            <option value="{{ $acc->id }}">{{ $accountLabel($acc) }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold">{{ __('Actual Revenue Account (To)') }} <span class="text-danger">*</span></label>
                                    <select name="revenue_account_id" class="form-select" required>
                                        <option value="">{{ __('Select Revenue Account') }}</option>
                                        @foreach($incomeAccounts as $acc)
                                            <option value="{{ $acc->id }}">{{ $accountLabel($acc) }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-6 col-md-3">
                                    <label class="form-label fw-semibold">{{ __('Conversion Day') }} <span class="text-danger">*</span></label>
                                    <input type="number" name="recognition_day" class="form-control" min="1" max="31" value="1" required>
                                </div>

                                <div class="col-6 col-md-3">
                                    <label class="form-label fw-semibold">{{ __('Conversion Month') }} <span class="text-danger">*</span></label>
                                    <select name="recognition_month" class="form-select" required>
                                        @foreach($monthNames as $mNum => $mLabel)
                                            <option value="{{ $mNum }}" @selected($mNum === 9)>{{ sprintf('%02d', $mNum) }} — {{ $mLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold">{{ __('Conversion Method') }} <span class="text-danger">*</span></label>
                                    <select name="recognition_method" class="form-select js-card-method" data-target="#modal_months_col" required>
                                        @foreach(\Modules\Accounting\Enums\RecognitionMethod::cases() as $method)
                                            <option value="{{ $method->value }}">{{ $method->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12 col-md-4 d-none" id="modal_months_col">
                                    <label class="form-label fw-semibold">{{ __('Number of Months') }}</label>
                                    <input type="number" name="installment_months" class="form-control" min="2" max="60" value="9">
                                </div>

                                <div class="col-12 col-md-4">
                                    <label class="form-label fw-semibold">{{ __('Execution Mode') }} <span class="text-danger">*</span></label>
                                    <select name="execution_mode" class="form-select" required>
                                        @foreach(\Modules\Accounting\Enums\RecognitionExecutionMode::cases() as $mode)
                                            <option value="{{ $mode->value }}">{{ $mode->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12 col-md-4">
                                    <label class="form-label fw-semibold">{{ __('Journal') }}</label>
                                    <select name="journal_id" class="form-select">
                                        <option value="">{{ __('Default General Journal') }}</option>
                                        @foreach($journals as $journal)
                                            <option value="{{ $journal->id }}">{{ $journal->code }} — {{ $journal->translate($locale)?->name ?? $journal->translate('ar')?->name }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="is_active" id="modal_is_active" value="1" checked>
                                        <label class="form-check-label fw-semibold" for="modal_is_active">{{ __('Active (included in automatic scheduled conversion)') }}</label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn btn-primary">
                                <i class="icon-base bx bx-save me-1"></i>
                                {{ __('Save Rule') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan
@endif
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;

    if ($) {
        $('#header_entity_id').on('change', function () {
            $('#entityFilterForm').trigger('submit');
        });

        $('.js-card-method').on('change', function () {
            const target = document.querySelector(this.dataset.target);
            if (!target) return;
            if ($(this).val() === 'monthly') {
                target.classList.remove('d-none');
            } else {
                target.classList.add('d-none');
            }
        });
    }
});
</script>
@endsection
