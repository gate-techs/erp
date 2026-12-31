@extends('layouts/contentNavbarLayout')

@php
    $locale = app()->getLocale();
    $accountName = $account->translate($locale)?->name
        ?? ($locale === 'ar' ? $account->translate('en')?->name : $account->translate('ar')?->name)
        ?? $account->code;
    $entityName = $account->entity?->translate($locale)?->name
        ?? $account->entity?->translate('ar')?->name
        ?? $account->entity?->code
        ?? '-';
    $currency = $account->entity?->currency ?? '';
    $typeColors = [
        'asset'       => 'primary',
        'liability'   => 'danger',
        'equity'      => 'warning',
        'income'      => 'success',
        'expense'     => 'info',
        'off_balance' => 'secondary',
    ];
    $typeColor = $typeColors[$account->account_type->value] ?? 'secondary';
    $statementUrl = route('accounting.reports.account-statement', [
        'entity_id'  => $account->entity_id,
        'account_id' => $account->id,
    ]);
    $ledgerUrl = route('accounting.reports.general-ledger', [
        'entity_id'  => $account->entity_id,
        'account_id' => $account->id,
    ]);
    $balanceDirection = $netBalance >= 0
        ? ($isDebitNormal ? __('Dr') : __('Cr'))
        : ($isDebitNormal ? __('Cr') : __('Dr'));
@endphp

@section('title', __('Account Details') . ': ' . $account->code . ' - ' . config('variables.templateName'))

@section('content')
<!-- Page Header -->
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2 flex-wrap">
            <i class="icon-base bx {{ $account->is_group ? 'bx-folder-open' : 'bx-receipt' }} text-primary font-24"></i>
            <span class="font-monospace text-primary">{{ $account->code }}</span>
            <span>{{ $accountName }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.accounts.index', ['entity_id' => $account->entity_id]) }}">{{ __('Chart of Accounts') }}</a></li>
                <li class="breadcrumb-item active">{{ $account->code }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
        @can('accounting.reports.account-statement')
            @if(!$account->is_group)
                <a href="{{ $statementUrl }}" class="btn btn-primary d-flex align-items-center gap-2 shadow-sm">
                    <i class="icon-base bx bx-file font-18"></i>
                    <span>{{ __('Account Statement') }}</span>
                </a>
            @endif
        @endcan

        @can('accounting.reports.general-ledger')
            @if(!$account->is_group)
                <a href="{{ $ledgerUrl }}" class="btn btn-outline-info d-flex align-items-center gap-2 shadow-xs">
                    <i class="icon-base bx bx-book-open font-18"></i>
                    <span>{{ __('General Ledger') }}</span>
                </a>
            @endif
        @endcan

        <a href="{{ route('accounting.accounts.index', ['entity_id' => $account->entity_id]) }}" class="btn btn-label-secondary d-flex align-items-center gap-2 shadow-xs">
            <i class="icon-base bx bx-arrow-back font-18"></i>
            <span>{{ __('Back to List') }}</span>
        </a>
    </div>
</div>

<!-- Financial Summary KPIs -->
@if(!$account->is_group || $movementsCount > 0)
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body py-3">
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <span class="text-muted small fw-semibold">{{ __('Current Balance') }}</span>
                    <span class="badge bg-label-primary">{{ $balanceDirection }}</span>
                </div>
                <div class="fw-bold fs-5 text-heading" style="font-variant-numeric: tabular-nums;">
                    {{ number_format(abs($netBalance), 3) }}
                    @if($currency)<small class="text-muted fw-normal font-12">{{ $currency }}</small>@endif
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body py-3">
                <div class="text-muted small fw-semibold mb-1">{{ __('Total Debit') }}</div>
                <div class="fw-bold fs-5 text-success" style="font-variant-numeric: tabular-nums;">
                    {{ number_format($totalDebit, 3) }}
                    @if($currency)<small class="text-muted fw-normal font-12">{{ $currency }}</small>@endif
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body py-3">
                <div class="text-muted small fw-semibold mb-1">{{ __('Total Credit') }}</div>
                <div class="fw-bold fs-5 text-danger" style="font-variant-numeric: tabular-nums;">
                    {{ number_format($totalCredit, 3) }}
                    @if($currency)<small class="text-muted fw-normal font-12">{{ $currency }}</small>@endif
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body py-3">
                <div class="text-muted small fw-semibold mb-1">{{ __('Posted Movements') }}</div>
                <div class="fw-bold fs-5 text-heading" style="font-variant-numeric: tabular-nums;">
                    {{ number_format($movementsCount) }}
                </div>
            </div>
        </div>
    </div>
</div>
@endif

<div class="row g-4 mb-4">
    <!-- Account Overview -->
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="icon-base bx bx-info-circle text-primary font-20"></i>
                    <h6 class="fw-bold mb-0">{{ __('Account Overview') }}</h6>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-label-{{ $typeColor }}">{{ $account->account_type->label() }}</span>
                    @if($account->normal_balance === 'debit')
                        <span class="badge bg-label-success">{{ __('Debit') }}</span>
                    @else
                        <span class="badge bg-label-info">{{ __('Credit') }}</span>
                    @endif
                </div>
            </div>
            <div class="card-body pt-4">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="text-muted small d-block">{{ __('Account Code') }}</label>
                        <span class="badge bg-label-secondary font-monospace font-13">{{ $account->code }}</span>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="text-muted small d-block">{{ __('Accounting Entity') }}</label>
                        <span class="fw-semibold text-heading">{{ $entityName }}</span>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="text-muted small d-block">{{ __('Account Name (Arabic)') }}</label>
                        <span class="fw-semibold text-heading">{{ $account->translate('ar')?->name ?? '-' }}</span>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="text-muted small d-block">{{ __('Account Name (English)') }}</label>
                        <span class="fw-semibold text-heading">{{ $account->translate('en')?->name ?? '-' }}</span>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="text-muted small d-block">{{ __('Parent Account') }}</label>
                        @if($account->parent)
                            <a href="{{ route('accounting.accounts.show', $account->parent->id) }}" class="fw-semibold text-primary text-hover-underline">
                                <span class="font-monospace">{{ $account->parent->code }}</span> - {{ $account->parent->translate($locale)?->name ?? $account->parent->translate('ar')?->name ?? '-' }}
                            </a>
                        @else
                            <span class="text-muted">{{ __('Root Account') }}</span>
                        @endif
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="text-muted small d-block">{{ __('Level') }}</label>
                        <span class="fw-semibold text-heading">{{ __('Level') }} {{ $account->level }}</span>
                    </div>

                    @if(count($path) > 1)
                    <div class="col-12">
                        <label class="text-muted small d-block mb-1">{{ __('Account Path') }}</label>
                        <div class="d-flex flex-wrap align-items-center gap-1 small">
                            @foreach($path as $i => $node)
                                @if($i > 0)
                                    <i class="icon-base bx {{ $locale === 'ar' ? 'bx-chevron-left' : 'bx-chevron-right' }} text-muted"></i>
                                @endif
                                @if($node['id'] === $account->id)
                                    <span class="badge bg-label-primary font-monospace">{{ $node['code'] }} - {{ $node['name'] }}</span>
                                @else
                                    <a href="{{ route('accounting.accounts.show', $node['id']) }}" class="badge bg-label-secondary text-heading text-decoration-none font-monospace">
                                        {{ $node['code'] }} - {{ $node['name'] }}
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    </div>
                    @endif

                    @if($account->translate('ar')?->description || $account->translate('en')?->description)
                    <div class="col-12 pt-2 border-top">
                        <div class="row g-3">
                            @if($account->translate('ar')?->description)
                            <div class="col-12 col-md-6">
                                <label class="text-muted small d-block">{{ __('Description (Arabic)') }}</label>
                                <p class="mb-0 text-heading">{{ $account->translate('ar')->description }}</p>
                            </div>
                            @endif
                            @if($account->translate('en')?->description)
                            <div class="col-12 col-md-6">
                                <label class="text-muted small d-block">{{ __('Description (English)') }}</label>
                                <p class="mb-0 text-heading">{{ $account->translate('en')->description }}</p>
                            </div>
                            @endif
                        </div>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Properties & Status Sidebar -->
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center gap-2">
                <i class="icon-base bx bx-slider-alt text-primary font-20"></i>
                <h6 class="fw-bold mb-0">{{ __('Account Settings & Status') }}</h6>
            </div>
            <div class="card-body pt-4">
                <ul class="list-unstyled mb-0 d-flex flex-column gap-3">
                    <li class="d-flex align-items-center justify-content-between">
                        <span class="text-muted small">{{ __('Status') }}</span>
                        @if($account->is_deprecated)
                            <span class="badge bg-label-secondary"><i class="icon-base bx bx-archive me-1 font-12"></i>{{ __('Deprecated') }}</span>
                        @elseif($account->is_active)
                            <span class="badge bg-label-success"><i class="icon-base bx bx-check-circle me-1 font-12"></i>{{ __('Active') }}</span>
                        @else
                            <span class="badge bg-label-danger"><i class="icon-base bx bx-x-circle me-1 font-12"></i>{{ __('Inactive') }}</span>
                        @endif
                    </li>
                    <li class="d-flex align-items-center justify-content-between">
                        <span class="text-muted small">{{ __('Account Nature') }}</span>
                        @if($account->is_group)
                            <span class="badge bg-label-secondary"><i class="icon-base bx bx-folder me-1 font-12"></i>{{ __('Group') }}</span>
                        @else
                            <span class="badge bg-label-primary"><i class="icon-base bx bx-receipt me-1 font-12"></i>{{ __('Posting') }}</span>
                        @endif
                    </li>
                    <li class="d-flex align-items-center justify-content-between">
                        <span class="text-muted small">{{ __('Allow Posting') }}</span>
                        <span class="badge bg-label-{{ $account->allow_posting ? 'success' : 'secondary' }}">
                            {{ $account->allow_posting ? __('Yes') : __('No') }}
                        </span>
                    </li>
                    <li class="d-flex align-items-center justify-content-between">
                        <span class="text-muted small">{{ __('Reconcilable') }}</span>
                        <span class="badge bg-label-{{ $account->reconcile ? 'info' : 'secondary' }}">
                            {{ $account->reconcile ? __('Yes') : __('No') }}
                        </span>
                    </li>
                    <li class="d-flex align-items-center justify-content-between pt-2 border-top">
                        <span class="text-muted small">{{ __('Created By') }}</span>
                        <span class="fw-semibold text-heading small">{{ $account->creator?->name ?? '-' }}</span>
                    </li>
                    <li class="d-flex align-items-center justify-content-between">
                        <span class="text-muted small">{{ __('Created At') }}</span>
                        <span class="text-muted small font-monospace">{{ $account->created_at?->format('Y-m-d H:i') ?? '-' }}</span>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Sub-Accounts (for Group Accounts) -->
@if($account->children->isNotEmpty())
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center gap-2">
            <i class="icon-base bx bx-git-branch text-primary font-20"></i>
            <h6 class="fw-bold mb-0">{{ __('Sub-accounts') }} ({{ $account->children->count() }})</h6>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 130px;">{{ __('Account Code') }}</th>
                    <th>{{ __('Account Name') }}</th>
                    <th class="text-center">{{ __('Account Nature') }}</th>
                    <th class="text-center">{{ __('Status') }}</th>
                    <th class="text-end" style="width: 180px;">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($account->children as $child)
                    @php
                        $childName = $child->translate($locale)?->name ?? $child->translate('ar')?->name ?? '-';
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('accounting.accounts.show', $child->id) }}" class="fw-bold font-monospace text-primary text-hover-underline">
                                {{ $child->code }}
                            </a>
                        </td>
                        <td>
                            <a href="{{ route('accounting.accounts.show', $child->id) }}" class="fw-semibold text-heading text-hover-underline">
                                {{ $childName }}
                            </a>
                        </td>
                        <td class="text-center">
                            @if($child->is_group)
                                <span class="badge bg-label-secondary">{{ __('Group') }}</span>
                            @else
                                <span class="badge bg-label-primary">{{ __('Posting') }}</span>
                            @endif
                        </td>
                        <td class="text-center">
                            @if($child->is_deprecated)
                                <span class="badge bg-label-secondary">{{ __('Deprecated') }}</span>
                            @elseif($child->is_active)
                                <span class="badge bg-label-success">{{ __('Active') }}</span>
                            @else
                                <span class="badge bg-label-danger">{{ __('Inactive') }}</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <a href="{{ route('accounting.accounts.show', $child->id) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Account Details') }}">
                                    <i class="icon-base bx bx-show"></i>
                                </a>
                                @can('accounting.reports.account-statement')
                                    @if(!$child->is_group)
                                        <a href="{{ route('accounting.reports.account-statement', ['entity_id' => $child->entity_id, 'account_id' => $child->id]) }}" class="btn btn-sm btn-outline-info" title="{{ __('Account Statement') }}">
                                            <i class="icon-base bx bx-file"></i>
                                        </a>
                                    @endif
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<!-- Recent Posted Movements -->
@if(!$account->is_group || $recentLines->isNotEmpty())
<div class="card shadow-sm border-0">
    <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2">
            <i class="icon-base bx bx-list-ul text-primary font-20"></i>
            <h6 class="fw-bold mb-0">{{ __('Recent Posted Movements') }}</h6>
            @if($movementsCount > 0)
                <span class="badge bg-label-secondary">{{ $recentLines->count() }} / {{ number_format($movementsCount) }}</span>
            @endif
        </div>
        @can('accounting.reports.account-statement')
            @if(!$account->is_group)
                <a href="{{ $statementUrl }}" class="btn btn-sm btn-primary d-flex align-items-center gap-1">
                    <i class="icon-base bx bx-file font-16"></i>
                    <span>{{ __('View Full Account Statement') }}</span>
                </a>
            @endif
        @endcan
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 110px;">{{ __('Date') }}</th>
                    <th style="width: 140px;">{{ __('Entry #') }}</th>
                    <th>{{ __('Journal') }}</th>
                    <th>{{ __('Cost Center') }}</th>
                    <th>{{ __('Description') }}</th>
                    <th class="text-end" style="width: 130px;">{{ __('Debit') }}</th>
                    <th class="text-end" style="width: 130px;">{{ __('Credit') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentLines as $line)
                    <tr>
                        <td class="text-muted text-nowrap">{{ $line->journalEntry?->entry_date?->format('Y-m-d') ?? '-' }}</td>
                        <td class="text-nowrap">
                            @if($line->journalEntry)
                                <a href="{{ route('accounting.journal-entries.show', $line->journal_entry_id) }}" class="badge bg-label-primary text-decoration-none fw-semibold font-monospace">
                                    {{ $line->journalEntry->entry_number }}
                                </a>
                            @else
                                -
                            @endif
                        </td>
                        <td class="text-muted small">{{ $line->journalEntry?->journal?->translate($locale)?->name ?? $line->journalEntry?->journal?->code ?? '-' }}</td>
                        <td class="text-muted small">{{ $line->costCenter?->translate($locale)?->name ?? '-' }}</td>
                        <td>
                            <span>{{ $line->description ?: ($line->journalEntry?->narration ?? '-') }}</span>
                            @if($line->partner_name)
                                <small class="text-muted d-block"><i class="icon-base bx bx-user font-12"></i> {{ $line->partner_name }}</small>
                            @endif
                        </td>
                        <td class="text-end fw-semibold {{ (float) $line->debit > 0 ? 'text-success' : 'text-muted' }}" style="font-variant-numeric: tabular-nums;">
                            {{ (float) $line->debit > 0 ? number_format((float) $line->debit, 3) : '—' }}
                        </td>
                        <td class="text-end fw-semibold {{ (float) $line->credit > 0 ? 'text-danger' : 'text-muted' }}" style="font-variant-numeric: tabular-nums;">
                            {{ (float) $line->credit > 0 ? number_format((float) $line->credit, 3) : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted">
                            {{ __('No posted movements recorded for this account yet.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
