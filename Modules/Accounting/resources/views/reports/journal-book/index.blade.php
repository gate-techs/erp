@extends('layouts/contentNavbarLayout')

@section('title', __('Journal Book') . ' - ' . config('variables.templateName'))

@section('page-style')
<style>
    .jb-entry { border: 1px solid #e5e7eb; border-radius: 10px; margin-bottom: 12px; overflow: hidden; }
    .jb-entry-header { background: #f8fafc; padding: 8px 12px; font-size: 12.5px; display: flex; flex-wrap: wrap; gap: 14px; }
    .jb-table { width: 100%; font-size: 12.5px; margin: 0; }
    .jb-table th { background: #ffffff; font-size: 11.5px; color: #475569; padding: 6px 10px; }
    .jb-table td { padding: 6px 10px; border-top: 1px solid #f1f5f9; }
    .jb-num { text-align: end; font-variant-numeric: tabular-nums; white-space: nowrap; }
</style>
@endsection

@section('content')
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('Journal Book') }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Journal Book') }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex align-items-center gap-2">
        @can('accounting.reports.export')
            <a href="{{ route('accounting.reports.journal-book.export', request()->all()) }}" class="btn btn-label-success">
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
        @endcan

        @can('accounting.reports.print')
            <a href="{{ route('accounting.reports.journal-book.print', array_merge(request()->all(), ['orientation' => 'landscape'])) }}" target="_blank" class="btn btn-primary">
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
        <form method="GET" action="{{ route('accounting.reports.journal-book') }}">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Accounting Entity') }}</label>
                    <select name="entity_id" class="form-select">
                        <option value="">{{ __('All Entities') }}</option>
                        @foreach($filterOptions['entities'] as $entity)
                            <option value="{{ $entity->id }}" @selected((string) request('entity_id') === (string) $entity->id)>{{ $entity->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Journal') }}</label>
                    <select name="journal_id" class="form-select">
                        <option value="">{{ __('All Journals') }}</option>
                        @foreach($filterOptions['journals'] as $journal)
                            <option value="{{ $journal->id }}" @selected((string) request('journal_id') === (string) $journal->id)>{{ $journal->name }} ({{ $journal->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold">{{ __('From Date') }}</label>
                    <input type="date" name="from_date" class="form-control" value="{{ $filters['from_date'] }}">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold">{{ __('To Date') }}</label>
                    <input type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] }}">
                </div>
                <div class="col-12 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="bx bx-search me-1"></i> {{ __('Search') }}</button>
                </div>
            </div>
            <div class="form-check form-switch mt-3">
                <input class="form-check-input" type="checkbox" name="status" value="all" id="showAllStatus" @checked($filters['status'] === 'all')>
                <label class="form-check-label small" for="showAllStatus">{{ __('Include drafts and cancelled entries') }}</label>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card"><div class="card-body py-3">
            <div class="text-muted small">{{ __('Entries') }}</div>
            <div class="fw-bold fs-5">{{ number_format($summary['entries_count']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card"><div class="card-body py-3">
            <div class="text-muted small">{{ __('Lines') }}</div>
            <div class="fw-bold fs-5">{{ number_format($summary['lines_count']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card"><div class="card-body py-3">
            <div class="text-muted small">{{ __('Total Debit') }}</div>
            <div class="fw-bold fs-5 text-success">{{ number_format($summary['total_debit'], 3) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card"><div class="card-body py-3">
            <div class="text-muted small">{{ __('Total Credit') }}</div>
            <div class="fw-bold fs-5 text-danger">{{ number_format($summary['total_credit'], 3) }}</div>
        </div></div>
    </div>
</div>

@if(!$summary['is_balanced'])
    <div class="alert alert-danger d-flex align-items-center">
        <i class="bx bx-error-circle me-2 font-18"></i>
        {{ __('The journal book is not balanced. Total debit and total credit must be equal.') }}
    </div>
@endif

@forelse($journals as $group)
    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="mb-0 fw-bold">{{ $group['name'] }}</h6>
            <div class="d-flex gap-3 small">
                <span>{{ __('Entries') }}: <strong>{{ $group['entries_count'] }}</strong></span>
                <span class="text-success">{{ __('Debit') }}: <strong>{{ number_format($group['total_debit'], 3) }}</strong></span>
                <span class="text-danger">{{ __('Credit') }}: <strong>{{ number_format($group['total_credit'], 3) }}</strong></span>
            </div>
        </div>
        <div class="card-body">
            @foreach($group['entries'] as $entry)
                <div class="jb-entry">
                    <div class="jb-entry-header">
                        <span class="fw-bold text-primary">{{ $entry->entry_number }}</span>
                        <span><i class="bx bx-calendar me-1"></i>{{ $entry->entry_date?->format('Y-m-d') }}</span>
                        <span class="badge {{ $entry->status->badgeClass() }}">{{ $entry->status->label() }}</span>
                        @if($entry->reference)<span class="text-muted">{{ $entry->reference }}</span>@endif
                        @if($entry->is_reversal)<span class="badge bg-label-danger">{{ __('Reversal') }}</span>@endif
                        <span class="ms-auto text-muted">{{ $entry->narration }}</span>
                    </div>
                    <table class="jb-table">
                        <thead>
                            <tr>
                                <th style="width: 120px;">{{ __('Code') }}</th>
                                <th>{{ __('Account') }}</th>
                                <th>{{ __('Description') }}</th>
                                <th style="width: 140px;">{{ __('Cost Center') }}</th>
                                <th style="width: 110px;" class="jb-num">{{ __('Debit') }}</th>
                                <th style="width: 110px;" class="jb-num">{{ __('Credit') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($entry->lines as $line)
                                <tr>
                                    <td class="font-monospace">{{ $line->account?->code }}</td>
                                    <td>{{ $line->account?->name }}</td>
                                    <td class="text-muted">{{ $line->description }}</td>
                                    <td>{{ $line->costCenter?->name }}</td>
                                    <td class="jb-num">{{ (float) $line->debit > 0 ? number_format((float) $line->debit, 3) : '' }}</td>
                                    <td class="jb-num">{{ (float) $line->credit > 0 ? number_format((float) $line->credit, 3) : '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
        </div>
    </div>
@empty
    <div class="card"><div class="card-body text-center text-muted py-5">
        <i class="bx bx-file-blank font-24 d-block mb-2"></i>
        {{ __('No journal entries in this period.') }}
    </div></div>
@endforelse
@endsection
