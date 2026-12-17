@extends('layouts/contentNavbarLayout')

@section('title', __('Fiscal Year Closing') . ' - ' . config('variables.templateName'))

@section('content')
@php
    $locale = app()->getLocale();
    $yearName = $model->translate($locale)?->name ?? $model->translate('ar')?->name ?? ($model->start_date?->format('Y') . ' - ' . $model->end_date?->format('Y'));
@endphp

<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-lock-alt text-primary font-24"></i>
            <span>{{ __('Fiscal Year Closing') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.dashboard') }}">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.fiscal-years.index') }}">{{ __('Fiscal Years') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Closing') }}</li>
            </ol>
        </nav>
    </div>

    <div class="text-end">
        <div class="fw-bold">{{ $yearName }}</div>
        <small class="text-muted">{{ $model->start_date?->format('Y-m-d') }} — {{ $model->end_date?->format('Y-m-d') }}</small>
    </div>
</div>

@if(session('error'))
    <div class="alert alert-danger d-flex align-items-start mb-4" role="alert">
        <i class="icon-base bx bx-error-circle me-2 font-20"></i>
        <div>{{ session('error') }}</div>
    </div>
@endif

@if(!empty($preview['blockers']))
    <div class="alert alert-warning mb-4" role="alert">
        <div class="fw-semibold mb-2 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-block"></i>
            <span>{{ __('Closing is not possible yet') }}</span>
        </div>
        <ul class="mb-0 ps-3 small">
            @foreach($preview['blockers'] as $blocker)
                <li>{{ $blocker }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="text-muted small mb-1">{{ __('Total revenue to close') }}</div>
                <div class="h5 mb-0">{{ number_format($preview['revenue'], 3) }}</div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="text-muted small mb-1">{{ __('Total expense to close') }}</div>
                <div class="h5 mb-0">{{ number_format($preview['expense'], 3) }}</div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="text-muted small mb-1">
                    {{ $preview['result'] === 'profit' ? __('Net profit') : ($preview['result'] === 'loss' ? __('Net loss') : __('No result')) }}
                </div>
                <div class="h5 mb-0 {{ $preview['result'] === 'loss' ? 'text-danger' : 'text-success' }}">
                    {{ number_format(abs($preview['net']), 3) }}
                </div>
                <small class="text-muted">
                    {{ __('To retained earnings') }}:
                    {{ $preview['retained_account_name'] ?: __('not set yet') }}
                </small>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-transparent border-bottom py-3">
        <h6 class="fw-bold mb-0">{{ __('Closing entry lines') }}</h6>
        <small class="text-muted">
            {{ __('Every account below is zeroed: income accounts are debited, expense accounts are credited, and the net goes to retained earnings.') }}
        </small>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th>{{ __('Account') }}</th>
                    <th>{{ __('Type') }}</th>
                    <th class="text-end">{{ __('Balance') }}</th>
                    <th class="text-end">{{ __('Debit') }}</th>
                    <th class="text-end">{{ __('Credit') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($preview['lines'] as $line)
                    <tr>
                        <td>{{ $line['name'] }}</td>
                        <td>{{ $line['type'] === 'income' ? __('Revenue') : __('Expense') }}</td>
                        <td class="text-end">{{ number_format($line['balance'], 3) }}</td>
                        <td class="text-end">{{ $line['debit'] > 0 ? number_format($line['debit'], 3) : '—' }}</td>
                        <td class="text-end">{{ $line['credit'] > 0 ? number_format($line['credit'], 3) : '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">{{ __('No balances to close in this fiscal year.') }}</td>
                    </tr>
                @endforelse
            </tbody>
            @if(!empty($preview['lines']))
                <tfoot class="table-light">
                    <tr class="fw-bold">
                        <td colspan="2">{{ __('Retained earnings') }}</td>
                        <td class="text-end">{{ number_format($preview['net'], 3) }}</td>
                        <td class="text-end">{{ $preview['net'] < 0 ? number_format(abs($preview['net']), 3) : '—' }}</td>
                        <td class="text-end">{{ $preview['net'] > 0 ? number_format($preview['net'], 3) : '—' }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
    <div class="card-body border-top d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
        <small class="text-muted">
            {{ __('Entry date') }}: {{ $preview['entry_date'] }} — {{ __('Reference') }}: {{ $preview['reference'] }}
        </small>

        <div class="d-flex gap-2">
            <a href="{{ route('accounting.fiscal-years.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('Cancel') }}</a>

            @can('accounting.fiscal-years.edit')
                <form method="POST" action="{{ route('accounting.fiscal-years.closing.store', $model->id) }}" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-danger btn-sm" @disabled(!$preview['allowed'])>
                        <i class="icon-base bx bx-lock-alt me-1"></i>
                        {{ __('Confirm closing') }}
                    </button>
                </form>
            @endcan
        </div>
    </div>
</div>
@endsection
