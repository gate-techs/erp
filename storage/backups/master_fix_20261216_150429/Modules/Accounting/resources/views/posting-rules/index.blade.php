@extends('layouts/contentNavbarLayout')

@section('title', __('Account Routing Settings') . ' - ' . config('variables.templateName'))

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
    <form method="POST" action="{{ route('accounting.posting-rules.update', $selectedEntity->id) }}">
        @csrf
        @method('PUT')

        <!-- Section Title -->
        <div class="d-flex align-items-center justify-content-between mb-3">
            <h5 class="fw-bold mb-0 d-flex align-items-center gap-2">
                <i class="icon-base bx bx-shopping-bag text-success"></i>
                <span>{{ __('Default Purchase Routing Settings') }}</span>
            </h5>
            @can('accounting.posting-rules.edit')
                <button type="submit" class="btn btn-primary px-4 shadow-sm">
                    <i class="icon-base bx bx-save me-1"></i>
                    {{ __('Save Settings') }}
                </button>
            @endcan
        </div>

        <!-- Stacked Rule Cards -->
        @foreach($purchaseRules as $rule)
            <div class="card shadow-sm border-0 mb-3">
                <div class="card-header bg-transparent border-bottom py-3 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
                    <div>
                        <h6 class="fw-bold mb-1">{{ $rule->title }}</h6>
                        @if($rule->description)
                            <small class="text-muted">{{ $rule->description }}</small>
                        @endif
                    </div>

                    <div class="d-flex align-items-center gap-3 flex-shrink-0">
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

                <div class="card-body py-3">
                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold small text-success mb-1 d-flex align-items-center gap-1">
                                <i class="icon-base bx bx-plus-circle"></i>
                                <span>{{ __('Debit Side (Debit)') }}</span>
                            </label>
                            <select name="rules[{{ $rule->id }}][debit_account_id]"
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
                        </div>

                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold small text-danger mb-1 d-flex align-items-center gap-1">
                                <i class="icon-base bx bx-minus-circle"></i>
                                <span>{{ __('Credit Side (Credit)') }}</span>
                            </label>
                            <select name="rules[{{ $rule->id }}][credit_account_id]"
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
                        </div>

                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold small text-heading mb-1">
                                {{ __('Dedicated Journal') }}
                            </label>
                            <select name="rules[{{ $rule->id }}][journal_id]"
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
                        </div>
                    </div>
                </div>
            </div>
        @endforeach

        @can('accounting.posting-rules.edit')
            <div class="d-flex justify-content-end mt-3">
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
    if ($) {
        $('#header_entity_id').on('change', function () {
            $('#entityFilterForm').trigger('submit');
        });
    }
});
</script>
@endsection
