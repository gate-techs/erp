@extends('layouts/contentNavbarLayout')

@section('title', __('Recurring Entries') . ' - ' . config('variables.templateName'))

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

<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-repeat text-primary font-24"></i>
            <span>{{ __('Recurring Entries') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.dashboard') }}">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Recurring Entries') }}</li>
            </ol>
        </nav>
    </div>

    @if($entities->count() > 1)
        <div style="min-width: 260px;">
            <form method="GET" action="{{ route('accounting.recurring-entries.index') }}" class="m-0">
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

@if(session('success'))
    <div class="alert alert-success d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-check-circle me-2 font-20"></i>
        <div>{{ session('success') }}</div>
    </div>
@endif

@if(!$selectedEntity)
    <div class="alert alert-info">{{ __('Please create an accounting entity first.') }}</div>
@else
    <div class="alert alert-info d-flex align-items-start mb-4" role="alert">
        <i class="icon-base bx bx-info-circle me-2 font-20"></i>
        <div class="small">
            {{ __('Every template generates one entry per month on its run date. The accounts come from the routing rule you pick, or from the accounts set here. The same month is never generated twice.') }}
        </div>
    </div>

    <!-- Form -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-transparent border-bottom py-3">
            <h6 class="fw-bold mb-0">{{ $editing ? __('Edit recurring entry') : __('New recurring entry') }}</h6>
        </div>
        <div class="card-body">
            <form method="POST"
                  action="{{ $editing
                        ? route('accounting.recurring-entries.update', ['entityId' => $selectedEntity->id, 'id' => $editing->id])
                        : route('accounting.recurring-entries.store', $selectedEntity->id) }}">
                @csrf
                @if($editing)
                    @method('PUT')
                @endif

                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold">{{ __('Name') }}</label>
                        <input type="text" name="name" class="form-control" required value="{{ old('name', $editing->name ?? '') }}">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold">{{ __('Narration') }}</label>
                        <input type="text" name="narration" class="form-control" value="{{ old('narration', $editing->narration ?? '') }}">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold">{{ __('Amount') }}</label>
                        <input type="number" step="0.001" min="0.001" name="amount" class="form-control" required value="{{ old('amount', $editing->amount ?? '') }}">
                    </div>

                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold">{{ __('Routing rule (optional)') }}</label>
                        <select name="rule_key" class="form-select">
                            <option value="">{{ __('No rule — use the accounts below') }}</option>
                            @foreach($rules as $rule)
                                <option value="{{ $rule->rule_key }}" @selected(old('rule_key', $editing->rule_key ?? '') === $rule->rule_key)>
                                    {{ $rule->title }}
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('When a rule is chosen, its accounts and journal are used and the three fields below are ignored.') }}</div>
                    </div>

                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold text-success">{{ __('Debit Account') }}</label>
                        <select name="debit_account_id" class="form-select select2" data-control="select2">
                            <option value="">{{ __('Select Debit Account') }}</option>
                            @foreach($accounts as $acc)
                                <option value="{{ $acc->id }}" @selected((int) old('debit_account_id', $editing->debit_account_id ?? 0) === $acc->id)>{{ $accountLabel($acc) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold text-danger">{{ __('Credit Account') }}</label>
                        <select name="credit_account_id" class="form-select select2" data-control="select2">
                            <option value="">{{ __('Select Credit Account') }}</option>
                            @foreach($accounts as $acc)
                                <option value="{{ $acc->id }}" @selected((int) old('credit_account_id', $editing->credit_account_id ?? 0) === $acc->id)>{{ $accountLabel($acc) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold">{{ __('Dedicated Journal') }}</label>
                        <select name="journal_id" class="form-select select2" data-control="select2">
                            <option value="">{{ __('Select Journal') }}</option>
                            @foreach($journals as $j)
                                <option value="{{ $j->id }}" @selected((int) old('journal_id', $editing->journal_id ?? 0) === $j->id)>{{ $journalLabel($j) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12 col-md-3">
                        <label class="form-label small fw-semibold">{{ __('Start date') }}</label>
                        <input type="date" name="start_date" class="form-control" required
                               value="{{ old('start_date', $editing?->start_date?->format('Y-m-d') ?? now()->toDateString()) }}">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label small fw-semibold">{{ __('End date (optional)') }}</label>
                        <input type="date" name="end_date" class="form-control"
                               value="{{ old('end_date', $editing?->end_date?->format('Y-m-d') ?? '') }}">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label small fw-semibold">{{ __('Day of month') }}</label>
                        <input type="number" name="day_of_month" min="1" max="28" class="form-control"
                               value="{{ old('day_of_month', $editing->day_of_month ?? 1) }}">
                    </div>
                    <div class="col-12 col-md-3 d-flex align-items-end gap-3">
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" name="auto_post" value="1" id="auto_post"
                                   @checked(old('auto_post', $editing->auto_post ?? true))>
                            <label class="form-check-label small" for="auto_post">{{ __('Auto-Post') }}</label>
                        </div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active"
                                   @checked(old('is_active', $editing->is_active ?? true))>
                            <label class="form-check-label small" for="is_active">{{ __('Active') }}</label>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2 mt-3">
                    @if($editing)
                        <a href="{{ route('accounting.recurring-entries.index', ['entity_id' => $selectedEntity->id]) }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
                    @endif
                    <button type="submit" class="btn btn-primary">
                        <i class="icon-base bx bx-save me-1"></i>
                        {{ $editing ? __('Save changes') : __('Add recurring entry') }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- List -->
    <div class="card shadow-sm border-0">
        <div class="card-header bg-transparent border-bottom py-3">
            <h6 class="fw-bold mb-0">{{ __('Recurring entries list') }}</h6>
        </div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('Name') }}</th>
                        <th>{{ __('Rule') }}</th>
                        <th>{{ __('Accounts') }}</th>
                        <th class="text-end">{{ __('Amount') }}</th>
                        <th>{{ __('Next run') }}</th>
                        <th>{{ __('Last run') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($entries as $entry)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $entry->name }}</div>
                                @if($entry->narration)<small class="text-muted">{{ $entry->narration }}</small>@endif
                            </td>
                            <td><code class="small">{{ $entry->rule_key ?: '—' }}</code></td>
                            <td class="small text-muted">
                                {{ $entry->debitAccount ? $accountLabel($entry->debitAccount) : '—' }}
                                <i class="icon-base bx bx-right-arrow-alt"></i>
                                {{ $entry->creditAccount ? $accountLabel($entry->creditAccount) : '—' }}
                            </td>
                            <td class="text-end">{{ number_format((float) $entry->amount, 3) }}</td>
                            <td>{{ $entry->next_run_date?->format('Y-m-d') ?? '—' }}</td>
                            <td>{{ $entry->last_run_at?->format('Y-m-d H:i') ?? '—' }}</td>
                            <td>
                                @if($entry->is_active)
                                    <span class="badge bg-label-success">{{ __('Active') }}</span>
                                @else
                                    <span class="badge bg-label-secondary">{{ __('Stopped') }}</span>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                <a href="{{ route('accounting.recurring-entries.index', ['entity_id' => $selectedEntity->id, 'edit' => $entry->id]) }}"
                                   class="btn btn-sm btn-icon btn-text-secondary"><i class="icon-base bx bx-edit"></i></a>

                                <form method="POST" action="{{ route('accounting.recurring-entries.toggle', ['entityId' => $selectedEntity->id, 'id' => $entry->id]) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-icon btn-text-secondary">
                                        <i class="icon-base bx {{ $entry->is_active ? 'bx-pause' : 'bx-play' }}"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">{{ __('No recurring entries yet.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
