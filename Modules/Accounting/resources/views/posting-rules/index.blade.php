@extends('layouts/contentNavbarLayout')

@section('title', __('Account Routing Settings') . ' - ' . config('variables.templateName'))

@section('page-style')
<style>
    .routing-rule .routing-card-toggle {
        cursor: pointer;
        user-select: none;
        transition: background-color 0.15s ease;
    }
    .routing-rule .routing-card-toggle:hover {
        background-color: rgba(var(--bs-primary-rgb), 0.03) !important;
    }
    .routing-rule .routing-chevron {
        transition: transform 0.2s ease;
    }
    .routing-rule .routing-card-toggle[aria-expanded="true"] .routing-chevron {
        transform: rotate(180deg);
    }
</style>
@endsection

@section('content')
@php
    $locale = app()->getLocale();
    $accountLabel = function ($acc) use ($locale) {
        if (!$acc) return '-';
        $name = $acc->translate($locale)?->name ?? $acc->translate('ar')?->name ?? $acc->code;
        return '[' . $acc->code . '] ' . $name;
    };
    $journalLabel = function ($j) use ($locale) {
        if (!$j) return '-';
        $name = $j->translate($locale)?->name ?? $j->translate('ar')?->name ?? $j->code;
        return '[' . $j->code . '] ' . $name;
    };
    $accountById = $accounts->keyBy('id');
    $journalById = $journals->keyBy('id');
    $incompleteTotal = collect($ruleGroups)->sum('incomplete');
@endphp

<!-- Page Header -->
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-git-compare text-primary font-24"></i>
            <span>{{ __('Account Routing Settings') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.dashboard') }}">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Account Routing Settings') }}</li>
            </ol>
        </nav>
    </div>

    @if($entities->count() > 1)
        <div style="min-width: 260px;">
            <form method="GET" action="{{ route('accounting.posting-rules.index') }}" id="entityFilterForm" class="m-0">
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
</div>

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
    <div class="alert alert-warning d-flex align-items-start mb-4" role="alert">
        <i class="icon-base bx bx-info-circle me-2 font-20"></i>
        <div>
            <div class="fw-semibold mb-1">{{ __('How automatic posting works') }}</div>
            <div class="small">
                {{ __('Every financial movement looks up its rule here and posts a journal entry with the accounts set below. No account is written into the code, so a rule that is stopped, missing, or missing one of its sides stops the operation with a clear message instead of posting to the wrong account.') }}
            </div>
            @if($incompleteTotal > 0)
                <div class="small mt-2 fw-semibold text-danger">
                    <i class="icon-base bx bx-error me-1"></i>
                    {{ __(':count rule(s) still need setup before their movements can be posted.', ['count' => $incompleteTotal]) }}
                </div>
            @endif
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge bg-label-{{ $pending['blocked'] > 0 ? 'warning' : 'success' }} fs-6">
                    <i class="icon-base bx {{ $pending['blocked'] > 0 ? 'bx-error' : 'bx-check-circle' }} me-1"></i>
                    {{ __('Movements needing setup') }}: {{ $pending['blocked'] }}
                </span>
                @if($pending['ready'] > 0)
                    <span class="badge bg-label-info fs-6">{{ __('Ready to post') }}: {{ $pending['ready'] }}</span>
                @endif
                <span class="badge bg-label-secondary fs-6">{{ __('Already posted') }}: {{ $pending['posted'] }}</span>
                <small class="text-muted">{{ __('The sweep runs automatically every ten minutes; the button runs it now.') }}</small>
            </div>

            @can('accounting.posting-rules.edit')
                <form method="POST" action="{{ route('accounting.posting-rules.run', $selectedEntity->id) }}" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-outline-primary btn-sm">
                        <i class="icon-base bx bx-play-circle me-1"></i>
                        {{ __('Run posting now') }}
                    </button>
                </form>
            @endcan
        </div>

        @if(session('routing_run'))
            @php
                $run = session('routing_run');
            @endphp
            <div class="card-body border-top pt-3">
                <div class="small">
                    <strong>{{ __('Run result') }}:</strong>
                    {{ __(':posted entries posted, :blocked movements needing setup, :skipped skipped.', ['posted' => $run['posted'], 'blocked' => $run['blocked'], 'skipped' => $run['skipped']]) }}
                </div>
                @if(!empty($run['warnings']))
                    <ul class="small text-danger mb-0 ps-3 mt-1">
                        @foreach($run['warnings'] as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif
    </div>

    <form method="POST" action="{{ route('accounting.posting-rules.update', $selectedEntity->id) }}" id="routingForm">
        @csrf
        @method('PUT')

        <!-- Toolbar -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <label class="form-label mb-0 small fw-semibold text-muted" for="moduleFilter">{{ __('Filter by module') }}</label>
                    <select id="moduleFilter" class="form-select form-select-sm" style="min-width: 220px;">
                        <option value="all">{{ __('All modules') }}</option>
                        @foreach($ruleGroups as $group)
                            <option value="{{ $group['module'] }}">{{ __($group['title']) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap">
                    @can('accounting.posting-rules.edit')
                        <button type="button" id="fillSuggestions" class="btn btn-outline-secondary btn-sm">
                            <i class="icon-base bx bx-wand-2 me-1"></i>
                            {{ __('Fill suggested accounts') }}
                        </button>
                        <button type="submit" class="btn btn-primary px-4 shadow-sm">
                            <i class="icon-base bx bx-save me-1"></i>
                            {{ __('Save Settings') }}
                        </button>
                    @endcan
                </div>
            </div>
        </div>

        @foreach($ruleGroups as $module => $group)
            <div class="routing-section mb-4" data-module="{{ $module }}">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h5 class="fw-bold mb-0 d-flex align-items-center gap-2">
                        <i class="icon-base bx {{ $module === 'purchases' ? 'bx-shopping-bag text-success' : ($module === 'students' ? 'bx-graduation text-primary' : ($module === 'inventory' ? 'bx-package text-info' : 'bx-store text-warning')) }}"></i>
                        <span>{{ __($group['title']) }}</span>
                        <span class="badge bg-label-secondary">{{ __(':count rules', ['count' => $group['rules']->count()]) }}</span>
                        @if($group['incomplete'] > 0)
                            <span class="badge bg-label-warning">{{ __(':count need setup', ['count' => $group['incomplete']]) }}</span>
                        @endif
                    </h5>
                </div>

                @foreach($group['rules'] as $rule)
                    @php
                        $suggestion = $suggestions[$rule->rule_key] ?? ['debit' => null, 'credit' => null, 'journal' => null];
                        $suggestedDebit = $suggestion['debit'] ? $accountById->get($suggestion['debit']) : null;
                        $suggestedCredit = $suggestion['credit'] ? $accountById->get($suggestion['credit']) : null;
                        $suggestedJournal = $suggestion['journal'] ? $journalById->get($suggestion['journal']) : null;
                        $isIncomplete = $incompleteRuleIds->contains($rule->id);
                    @endphp

                    <div class="card shadow-sm border-0 mb-3 routing-rule"
                         data-rule-key="{{ $rule->rule_key }}"
                         data-module="{{ $module }}"
                         data-suggested-debit="{{ $suggestion['debit'] }}"
                         data-suggested-credit="{{ $suggestion['credit'] }}"
                         data-suggested-journal="{{ $suggestion['journal'] }}">
                        <div class="card-header bg-transparent py-3 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 routing-card-toggle"
                             role="button"
                             tabindex="0"
                             data-bs-toggle="collapse"
                             data-bs-target="#rule_body_{{ $rule->id }}"
                             aria-expanded="false"
                             aria-controls="rule_body_{{ $rule->id }}">
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <i class="icon-base bx bx-chevron-down font-20 text-muted routing-chevron flex-shrink-0"></i>
                                <div class="min-w-0">
                                    <h6 class="fw-bold mb-0 d-flex align-items-center gap-2 flex-wrap">
                                        <span>{{ $rule->title }}</span>
                                        @if($isIncomplete)
                                            <span class="badge bg-label-warning">{{ __('Needs setup') }}</span>
                                        @elseif(!$rule->is_active)
                                            <span class="badge bg-label-secondary">{{ __('Stopped') }}</span>
                                        @else
                                            <span class="badge bg-label-success">{{ __('Active') }}</span>
                                        @endif
                                    </h6>
                                </div>
                            </div>

                            <div class="d-flex align-items-center gap-3 flex-shrink-0 routing-card-switches">
                                <div class="form-check form-switch m-0 d-flex align-items-center gap-2">
                                    <input class="form-check-input m-0"
                                           type="checkbox"
                                           name="rules[{{ $rule->id }}][auto_post]"
                                           id="auto_post_{{ $rule->id }}"
                                           value="1"
                                           @checked($rule->auto_post)>
                                    <label class="form-check-label small fw-semibold" for="auto_post_{{ $rule->id }}">
                                        {{ __('Auto-Post') }}
                                    </label>
                                </div>

                                <span class="text-muted opacity-50">|</span>

                                <div class="form-check form-switch m-0 d-flex align-items-center gap-2">
                                    <input class="form-check-input m-0"
                                           type="checkbox"
                                           name="rules[{{ $rule->id }}][is_active]"
                                           id="is_active_{{ $rule->id }}"
                                           value="1"
                                           @checked($rule->is_active)>
                                    <label class="form-check-label small fw-semibold" for="is_active_{{ $rule->id }}">
                                        {{ __('Active') }}
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="collapse routing-card-collapse" id="rule_body_{{ $rule->id }}">
                        <div class="card-body border-top py-3">
                            <div class="row g-3">
                                <div class="col-12 col-md-4">
                                    <label class="form-label fw-semibold small text-success mb-1 d-flex align-items-center gap-1">
                                        <i class="icon-base bx bx-plus-circle"></i>
                                        <span>{{ __('Debit Side (Debit)') }}</span>
                                    </label>
                                    <select name="rules[{{ $rule->id }}][debit_account_id]"
                                            id="debit_{{ $rule->id }}"
                                            class="form-select select2"
                                            data-control="select2"
                                            data-allow-clear="true"
                                            data-placeholder="{{ __('Select Debit Account') }}">
                                        <option value="">{{ __('Select Debit Account') }}</option>
                                        @foreach($accounts as $acc)
                                            <option value="{{ $acc->id }}" @selected($rule->debit_account_id === $acc->id)>
                                                {{ $accountLabel($acc) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @if(!$rule->debit_account_id)
                                        <div class="form-text">
                                            {{ __('Not set yet') }}@if($suggestedDebit) — {{ __('suggested') }}: {{ $accountLabel($suggestedDebit) }}@endif
                                        </div>
                                    @endif
                                </div>

                                <div class="col-12 col-md-4">
                                    <label class="form-label fw-semibold small text-danger mb-1 d-flex align-items-center gap-1">
                                        <i class="icon-base bx bx-minus-circle"></i>
                                        <span>{{ __('Credit Side (Credit)') }}</span>
                                    </label>
                                    <select name="rules[{{ $rule->id }}][credit_account_id]"
                                            id="credit_{{ $rule->id }}"
                                            class="form-select select2"
                                            data-control="select2"
                                            data-allow-clear="true"
                                            data-placeholder="{{ __('Select Credit Account') }}">
                                        <option value="">{{ __('Select Credit Account') }}</option>
                                        @foreach($accounts as $acc)
                                            <option value="{{ $acc->id }}" @selected($rule->credit_account_id === $acc->id)>
                                                {{ $accountLabel($acc) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @if(!$rule->credit_account_id)
                                        <div class="form-text">
                                            {{ __('Not set yet') }}@if($suggestedCredit) — {{ __('suggested') }}: {{ $accountLabel($suggestedCredit) }}@endif
                                        </div>
                                    @endif
                                </div>

                                <div class="col-12 col-md-4">
                                    <label class="form-label fw-semibold small text-heading mb-1">
                                        {{ __('Dedicated Journal') }}
                                    </label>
                                    <select name="rules[{{ $rule->id }}][journal_id]"
                                            id="journal_{{ $rule->id }}"
                                            class="form-select select2"
                                            data-control="select2"
                                            data-allow-clear="true"
                                            data-placeholder="{{ __('Select Journal') }}">
                                        <option value="">{{ __('Select Journal') }}</option>
                                        @foreach($journals as $j)
                                            <option value="{{ $j->id }}" @selected($rule->journal_id === $j->id)>
                                                {{ $journalLabel($j) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @if(!$rule->journal_id)
                                        <div class="form-text">
                                            {{ __('Not set yet') }}@if($suggestedJournal) — {{ __('suggested') }}: {{ $journalLabel($suggestedJournal) }}@endif
                                        </div>
                                    @endif
                                </div>
                            </div>

                            @php
                                $showCommission = (in_array($module, ['students', 'store'], true) && $rule->rule_key !== 'product_order_cogs')
                                    || !empty($rule->commission_account_id);
                                $commType = $rule->commission_type ?: 'none';
                                $commActive = $commType !== 'none' && !empty($rule->commission_account_id);
                                $commVal = $commType !== 'none' ? rtrim(rtrim(number_format((float) ($rule->commission_value ?? 0), 4, '.', ''), '0'), '.') : '0';
                                if ($commVal === '') { $commVal = '0'; }
                            @endphp

                            @if($showCommission)
                                <div class="commission-box mt-3 p-3 rounded-2 border bg-body-tertiary" data-rule-id="{{ $rule->id }}">
                                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                                        <div class="fw-semibold small text-info d-flex align-items-center gap-1">
                                            <i class="icon-base bx bx-receipt"></i>
                                            <span>{{ __('عمولة التحصيل / بوابة الدفع (طرف مدين إضافي - اختياري)') }}</span>
                                        </div>
                                        <span class="badge commission-status-badge {{ $commActive ? 'bg-label-info' : 'bg-label-secondary' }}">
                                            {{ $commActive ? __('عمولة مفعّلة') : __('بدون عمولة') }}
                                        </span>
                                    </div>

                                    <div class="row g-3 align-items-end">
                                        <div class="col-12 col-md-6">
                                            <label class="form-label fw-semibold small mb-1" for="commission_account_{{ $rule->id }}">
                                                {{ __('حساب العمولة (مدين)') }}
                                            </label>
                                            <select name="rules[{{ $rule->id }}][commission_account_id]"
                                                    id="commission_account_{{ $rule->id }}"
                                                    class="form-select select2 commission-account-select"
                                                    data-control="select2"
                                                    data-allow-clear="true"
                                                    data-placeholder="{{ __('اختر حساب العمولة (اختياري)') }}">
                                                <option value="">{{ __('اختر حساب العمولة (اختياري)') }}</option>
                                                @foreach($accounts as $acc)
                                                    <option value="{{ $acc->id }}" @selected($rule->commission_account_id === $acc->id)>
                                                        {{ $accountLabel($acc) }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div class="col-12 col-sm-6 col-md-3">
                                            <label class="form-label fw-semibold small mb-1" for="commission_type_{{ $rule->id }}">
                                                {{ __('نوع العمولة') }}
                                            </label>
                                            <select name="rules[{{ $rule->id }}][commission_type]"
                                                    id="commission_type_{{ $rule->id }}"
                                                    class="form-select commission-type-select">
                                                <option value="none" @selected($commType === 'none')>{{ __('بدون عمولة') }}</option>
                                                <option value="fixed" @selected($commType === 'fixed')>{{ __('مبلغ ثابت') }}</option>
                                                <option value="percentage" @selected($commType === 'percentage')>{{ __('نسبة مئوية %') }}</option>
                                            </select>
                                        </div>

                                        <div class="col-12 col-sm-6 col-md-3">
                                            <label class="form-label fw-semibold small mb-1" for="commission_value_{{ $rule->id }}">
                                                {{ __('قيمة العمولة') }}
                                            </label>
                                            <div class="input-group">
                                                <input type="number"
                                                       step="0.001"
                                                       min="0"
                                                       name="rules[{{ $rule->id }}][commission_value]"
                                                       id="commission_value_{{ $rule->id }}"
                                                       class="form-control commission-value-input"
                                                       value="{{ $commVal }}"
                                                       @disabled($commType === 'none')>
                                                <span class="input-group-text commission-unit-addon">
                                                    {{ $commType === 'percentage' ? '%' : ($selectedEntity->currency ?? 'KWD') }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="commission-hint small text-muted mt-2 {{ $commActive ? '' : 'd-none' }}">
                                        <i class="icon-base bx bx-transfer-alt me-1 text-info"></i>
                                        {{ __('عند الترحيل: يُسجّل الصافي (الإجمالي − العمولة) في الطرف المدين، والعمولة في حساب العمولة، والإجمالي في الطرف الدائن.') }}
                                    </div>
                                </div>
                            @endif
                        </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach

        @can('accounting.posting-rules.edit')
            <div class="d-flex justify-content-end mt-3 mb-4">
                <button type="submit" class="btn btn-primary px-4 shadow-sm">
                    <i class="icon-base bx bx-save me-1"></i>
                    {{ __('Save Settings') }}
                </button>
            </div>
        @endcan
    </form>
@endif
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    const form = document.getElementById('routingForm');

    if ($ && $('#header_entity_id').length) {
        $('#header_entity_id').on('change', function () {
            $('#entityFilterForm').trigger('submit');
        });
    }

    // Module filter: hides whole sections, never disables them, so a save
    // always submits every rule.
    const moduleFilter = document.getElementById('moduleFilter');
    if (moduleFilter) {
        moduleFilter.addEventListener('change', function () {
            const selected = this.value;
            document.querySelectorAll('.routing-section').forEach(function (section) {
                section.style.display = (selected === 'all' || section.dataset.module === selected) ? '' : 'none';
            });
        });
    }

    // Fill only the empty selects with the suggested accounts. Nothing is saved
    // until the accountant reviews the values and presses save.
    const fillButton = document.getElementById('fillSuggestions');
    if (fillButton && form) {
        const fields = {
            debit: { suffix: '[debit_account_id]', data: 'suggestedDebit' },
            credit: { suffix: '[credit_account_id]', data: 'suggestedCredit' },
            journal: { suffix: '[journal_id]', data: 'suggestedJournal' }
        };

        fillButton.addEventListener('click', function () {
            let filled = 0;

            form.querySelectorAll('.routing-rule').forEach(function (card) {
                Object.keys(fields).forEach(function (side) {
                    const field = fields[side];
                    const select = card.querySelector('select[name$="' + field.suffix + '"]');
                    const value = card.dataset[field.data];

                    if (!select || !value || select.value) {
                        return;
                    }

                    select.value = value;
                    if ($) { $(select).trigger('change'); }
                    filled++;
                });
            });

            if (filled > 0) {
                fillButton.classList.add('disabled');
            }
        });
    }

    // Prevent clicking the Active/Auto-Post switches from toggling card collapse
    document.querySelectorAll('.routing-card-switches').forEach(function (el) {
        el.addEventListener('click', function (e) {
            e.stopPropagation();
        });
    });

    // Ensure Select2 dropdowns inside collapsed cards fit full width when expanded
    document.querySelectorAll('.routing-card-collapse').forEach(function (collapseEl) {
        collapseEl.addEventListener('shown.bs.collapse', function () {
            if (!$) return;
            $(collapseEl).find('select.select2').each(function () {
                const $sel = $(this);
                if ($sel.hasClass('select2-hidden-accessible')) {
                    $sel.next('.select2-container').css('width', '100%');
                }
            });
        });
    });

    // Dynamic commission box controls
    const entityCurrency = @json($selectedEntity?->currency ?? 'KWD');

    function syncCommissionBox(box) {
        const typeSelect = box.querySelector('.commission-type-select');
        const accountSelect = box.querySelector('.commission-account-select');
        const valueInput = box.querySelector('.commission-value-input');
        const unitAddon = box.querySelector('.commission-unit-addon');
        const badge = box.querySelector('.commission-status-badge');
        const hint = box.querySelector('.commission-hint');

        if (!typeSelect || !valueInput) return;

        const type = typeSelect.value;
        const hasAccount = accountSelect && accountSelect.value !== '';
        const isActive = type !== 'none' && hasAccount;

        valueInput.disabled = (type === 'none');
        if (type === 'none') {
            valueInput.value = '0';
        }

        if (unitAddon) {
            unitAddon.textContent = (type === 'percentage') ? '%' : entityCurrency;
        }

        if (badge) {
            badge.className = 'badge commission-status-badge ' + (isActive ? 'bg-label-info' : 'bg-label-secondary');
            badge.textContent = isActive ? @json(__('عمولة مفعّلة')) : @json(__('بدون عمولة'));
        }

        if (hint) {
            hint.classList.toggle('d-none', !isActive);
        }
    }

    document.querySelectorAll('.commission-box').forEach(function (box) {
        const typeSelect = box.querySelector('.commission-type-select');
        const accountSelect = box.querySelector('.commission-account-select');

        if (typeSelect) {
            typeSelect.addEventListener('change', function () {
                syncCommissionBox(box);
            });
        }

        if (accountSelect) {
            if ($) {
                $(accountSelect).on('change', function () {
                    syncCommissionBox(box);
                });
            } else {
                accountSelect.addEventListener('change', function () {
                    syncCommissionBox(box);
                });
            }
        }
    });
});
</script>
@endsection
