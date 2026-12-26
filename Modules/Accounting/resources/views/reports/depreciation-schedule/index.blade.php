@extends('layouts/contentNavbarLayout')

@section('title', __('Depreciation Schedule') . ' - ' . config('variables.templateName'))

@section('content')
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('Depreciation Schedule') }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Depreciation Schedule') }}</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex align-items-center gap-2">
        @can('accounting.reports.export')
            <a href="{{ route('accounting.reports.depreciation-schedule.export', request()->all()) }}" class="btn btn-label-success">
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
        @endcan
        @can('accounting.reports.print')
            <a href="{{ route('accounting.reports.depreciation-schedule.print', request()->all()) }}" target="_blank" class="btn btn-primary">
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
        <form method="GET" action="{{ route('accounting.reports.depreciation-schedule') }}">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Accounting Entity') }}</label>
                    <select name="entity_id" class="form-select">
                        <option value="">{{ __('All Entities') }}</option>
                        @foreach($entities as $entity)
                            <option value="{{ $entity->id }}" @selected((string) request('entity_id') === (string) $entity->id)>{{ $entity->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Asset') }}</label>
                    <select name="asset_id" class="form-select">
                        <option value="">{{ __('All Assets') }}</option>
                        @foreach($assetOptions as $asset)
                            <option value="{{ $asset->id }}" @selected((string) request('asset_id') === (string) $asset->id)>{{ $asset->asset_code }} - {{ $asset->name }}</option>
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
                <div class="col-12 col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="bx bx-search me-1"></i> {{ __('Search') }}</button>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Status') }}</label>
                    <select name="status" class="form-select">
                        <option value="all">{{ __('All') }}</option>
                        <option value="pending" @selected($filters['status'] === 'pending')>{{ __('Pending') }}</option>
                        <option value="draft" @selected($filters['status'] === 'draft')>{{ __('Draft') }}</option>
                        <option value="posted" @selected($filters['status'] === 'posted')>{{ __('Posted') }}</option>
                    </select>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    @php
        $cards = [
            ['label' => __('Installments'), 'value' => number_format($summary['lines_count']), 'class' => 'primary'],
            ['label' => __('Total Depreciation'), 'value' => number_format($summary['total_amount'], 3), 'class' => 'info'],
            ['label' => __('Posted'), 'value' => number_format($summary['posted_amount'], 3), 'class' => 'success'],
            ['label' => __('Pending'), 'value' => number_format($summary['pending_amount'], 3), 'class' => 'warning'],
            ['label' => __('Draft'), 'value' => number_format($summary['draft_amount'], 3), 'class' => 'secondary'],
        ];
    @endphp
    @foreach($cards as $card)
        <div class="col-6 col-md">
            <div class="card">
                <div class="card-body">
                    <span class="text-muted small d-block mb-1">{{ $card['label'] }}</span>
                    <h5 class="mb-0 text-{{ $card['class'] }}">{{ $card['value'] }}</h5>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead>
                <tr>
                    <th>{{ __('Period') }}</th>
                    <th>{{ __('Date') }}</th>
                    <th>{{ __('Asset Code') }}</th>
                    <th>{{ __('Asset Name') }}</th>
                    <th class="text-center">{{ __('Installment') }}</th>
                    <th class="text-end">{{ __('Depreciation Amount') }}</th>
                    <th class="text-end">{{ __('Accumulated After') }}</th>
                    <th class="text-end">{{ __('Net Book Value After') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Journal Entry') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td class="font-monospace small">{{ $row['period_key'] }}</td>
                        <td>{{ $row['date'] }}</td>
                        <td class="fw-semibold">{{ $row['asset_code'] }}</td>
                        <td>{{ $row['asset_name'] }}</td>
                        <td class="text-center">{{ $row['period_number'] }} / {{ $row['total_periods'] }}</td>
                        <td class="text-end">{{ number_format($row['amount'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['accumulated_after'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['net_book_value_after'], 3) }}</td>
                        <td>
                            <span class="badge bg-label-{{ $row['status'] === 'posted' ? 'success' : ($row['status'] === 'draft' ? 'info' : 'warning') }}">
                                {{ __(ucfirst($row['status'])) }}
                            </span>
                        </td>
                        <td class="font-monospace small">{{ $row['entry_number'] ?: 'â€”' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-4">{{ __('No depreciation installments in this period.') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="fw-bold">
                    <td colspan="5">{{ __('Total') }}</td>
                    <td class="text-end">{{ number_format($summary['total_amount'], 3) }}</td>
                    <td colspan="4"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endsection
