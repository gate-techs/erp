@extends('layouts/contentNavbarLayout')

@section('title', __('Deferred Revenue Balances') . ' - ' . config('variables.templateName'))

@section('content')
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('Deferred Revenue Balances') }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Deferred Revenue Balances') }}</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex align-items-center gap-2">
        @can('accounting.reports.export')
            <a href="{{ route('accounting.reports.deferred-revenue.export', request()->all()) }}" class="btn btn-label-success">
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
        @endcan
        @can('accounting.reports.print')
            <a href="{{ route('accounting.reports.deferred-revenue.print', request()->all()) }}" target="_blank" class="btn btn-primary">
                <i class="bx bx-printer me-1"></i> {{ __('Print Report') }}
            </a>
        @endcan
    </div>
</div>

<div class="card mb-4">
    <div class="card-header bg-transparent border-bottom py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span class="fw-semibold small text-heading">{{ app()->getLocale() === 'ar' ? 'السنة المالية' : __('Fiscal Year') }}</span>
        @include('accounting::reports._fiscal-year-filter')
    </div>
    <div class="card-body">
        <form method="GET" action="{{ route('accounting.reports.deferred-revenue') }}">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">{{ __('Accounting Entity') }}</label>
                    <select name="entity_id" class="form-select">
                        <option value="">{{ __('All Entities') }}</option>
                        @foreach($entities as $entity)
                            <option value="{{ $entity->id }}" @selected((string) request('entity_id') === (string) $entity->id)>{{ $entity->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">{{ __('Recognition Rule') }}</label>
                    <select name="rule_id" class="form-select">
                        <option value="">{{ __('All Rules') }}</option>
                        @foreach($ruleOptions as $rule)
                            <option value="{{ $rule->id }}" @selected((string) request('rule_id') === (string) $rule->id)>{{ $rule->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold">{{ __('As Of Date') }}</label>
                    <input type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] }}">
                </div>
                <div class="col-12 col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="bx bx-search me-1"></i> {{ __('Search') }}</button>
                </div>
            </div>
            <div class="form-check form-switch mt-3">
                <input class="form-check-input" type="checkbox" name="include_inactive" value="1" id="includeInactive" @checked($filters['include_inactive'])>
                <label class="form-check-label small" for="includeInactive">{{ __('Include inactive rules') }}</label>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    @php
        $cards = [
            ['label' => __('Rules'), 'value' => number_format($summary['rules_count']), 'class' => 'primary'],
            ['label' => __('Original Deferred Amount'), 'value' => number_format($summary['original_amount'], 3), 'class' => 'info'],
            ['label' => __('Recognised Revenue'), 'value' => number_format($summary['recognised_amount'], 3), 'class' => 'success'],
            ['label' => __('Remaining Deferred Balance'), 'value' => number_format($summary['balance'], 3), 'class' => 'warning'],
        ];
    @endphp
    @foreach($cards as $card)
        <div class="col-6 col-md-3">
            <div class="card">
                <div class="card-body">
                    <span class="text-muted small d-block mb-1">{{ $card['label'] }}</span>
                    <h5 class="mb-0 text-{{ $card['class'] }}">{{ $card['value'] }}</h5>
                </div>
            </div>
        </div>
    @endforeach
</div>

@if(!empty($summary['shared_accounts']))
    <div class="alert alert-warning mb-3">
        {{ __('More than one rule posts to the same deferred account:') }}
        @foreach($summary['shared_accounts'] as $shared)
            <strong>{{ $shared['code'] }} {{ $shared['name'] }}</strong> ({{ $shared['rules'] }} {{ __('rules') }})@if(!$loop->last), @endif
        @endforeach
        - {{ __('the account balance is shown once in the total, and each rule shows the same account balance.') }}
    </div>
@endif

<div class="card">
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead>
                <tr>
                    <th>{{ __('Rule') }}</th>
                    <th>{{ __('Deferred Account') }}</th>
                    <th>{{ __('Revenue Account') }}</th>
                    <th class="text-center">{{ __('Installments') }}</th>
                    <th class="text-center">{{ __('Recognised Installments') }}</th>
                    <th class="text-center">{{ __('Remaining Installments') }}</th>
                    <th class="text-end">{{ __('Original Deferred Amount') }}</th>
                    <th class="text-end">{{ __('Recognised Amount') }}</th>
                    <th class="text-end">{{ __('Remaining Balance') }}</th>
                    <th class="text-end">{{ __('Next Recognition') }}</th>
                    <th>{{ __('Last Recognised') }}</th>
                    <th>{{ __('Status') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td class="fw-semibold">{{ $row['name'] }}</td>
                        <td class="font-monospace small">{{ $row['deferred_account']?->code }} {{ $row['deferred_account']?->name }}</td>
                        <td class="font-monospace small">{{ $row['revenue_account']?->code }} {{ $row['revenue_account']?->name }}</td>
                        <td class="text-center">{{ $row['installment_months'] }}</td>
                        <td class="text-center">{{ $row['runs_count'] }}</td>
                        <td class="text-center">{{ $row['remaining_months'] }}</td>
                        <td class="text-end">{{ number_format($row['original_amount'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['recognised_amount'], 3) }}</td>
                        <td class="text-end fw-semibold">{{ number_format($row['balance'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['next_amount'], 3) }}</td>
                        <td>{{ $row['last_recognized_at'] ?: 'â€”' }}</td>
                        <td>
                            <span class="badge bg-label-{{ $row['is_active'] ? 'success' : 'secondary' }}">{{ $row['is_active'] ? __('Active') : __('Inactive') }}</span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="12" class="text-center text-muted py-4">{{ __('No deferred revenue rules match these filters.') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="fw-bold">
                    <td colspan="6">{{ __('Total') }}</td>
                    <td class="text-end">{{ number_format($summary['original_amount'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['recognised_amount'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['balance'], 3) }}</td>
                    <td colspan="3"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endsection
