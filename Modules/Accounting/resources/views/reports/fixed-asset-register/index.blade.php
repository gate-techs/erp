@extends('layouts/contentNavbarLayout')

@section('title', __('Fixed Asset Register') . ' - ' . config('variables.templateName'))

@section('content')
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('Fixed Asset Register') }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Fixed Asset Register') }}</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex align-items-center gap-2">
        @can('accounting.reports.export')
            <a href="{{ route('accounting.reports.fixed-asset-register.export', request()->all()) }}" class="btn btn-label-success">
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
        @endcan
        @can('accounting.reports.print')
            <a href="{{ route('accounting.reports.fixed-asset-register.print', request()->all()) }}" target="_blank" class="btn btn-primary">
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
        <form method="GET" action="{{ route('accounting.reports.fixed-asset-register') }}">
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
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Status') }}</label>
                    <select name="status" class="form-select">
                        <option value="all">{{ __('All') }}</option>
                        <option value="active" @selected($filters['status'] === 'active')>{{ __('Active') }}</option>
                        <option value="paused" @selected($filters['status'] === 'paused')>{{ __('Paused') }}</option>
                        <option value="fully_depreciated" @selected($filters['status'] === 'fully_depreciated')>{{ __('Fully Depreciated') }}</option>
                        <option value="disposed" @selected($filters['status'] === 'disposed')>{{ __('Disposed / Sold') }}</option>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('As Of Date') }}</label>
                    <input type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] }}">
                </div>
                <div class="col-12 col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="bx bx-search me-1"></i> {{ __('Search') }}</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    @php
        $cards = [
            ['label' => __('Assets'), 'value' => number_format($summary['assets_count']), 'class' => 'primary'],
            ['label' => __('Total Cost'), 'value' => number_format($summary['cost'], 3), 'class' => 'info'],
            ['label' => __('Accumulated Depreciation'), 'value' => number_format($summary['accumulated'], 3), 'class' => 'warning'],
            ['label' => __('Net Book Value'), 'value' => number_format($summary['net_book_value'], 3), 'class' => 'success'],
            ['label' => __('Due But Not Posted'), 'value' => number_format($summary['pending_due'], 3), 'class' => 'danger'],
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
    <div class="card-header">
        <h5 class="mb-0">{{ __('Assets') }} ({{ $summary['active_count'] }} {{ __('active') }} / {{ $summary['paused_count'] }} {{ __('paused') }} / {{ $summary['fully_depreciated_count'] }} {{ __('fully depreciated') }} / {{ $summary['disposed_count'] }} {{ __('disposed') }})</h5>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead>
                <tr>
                    <th>{{ __('Asset Code') }}</th>
                    <th>{{ __('Asset Name') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Purchase Date') }}</th>
                    <th class="text-end">{{ __('Cost') }}</th>
                    <th class="text-end">{{ __('Salvage Value') }}</th>
                    <th class="text-end">{{ __('Opening Accumulated Depreciation') }}</th>
                    <th class="text-end">{{ __('Accumulated Depreciation') }}</th>
                    <th class="text-end">{{ __('Net Book Value') }}</th>
                    <th class="text-end">{{ __('Monthly Depreciation') }}</th>
                    <th class="text-end">{{ __('Due But Not Posted') }}</th>
                    <th class="text-center">{{ __('Useful Life (Months)') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td class="fw-semibold">{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td><span class="badge {{ $row['status']?->badgeClass() }}">{{ $row['status']?->label() }}</span></td>
                        <td>{{ $row['purchase_date'] }}</td>
                        <td class="text-end">{{ number_format($row['cost'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['salvage_value'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['opening_accumulated'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['accumulated'], 3) }}</td>
                        <td class="text-end fw-semibold">{{ number_format($row['net_book_value'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['monthly_depreciation'], 3) }}</td>
                        <td class="text-end text-danger">{{ number_format($row['pending_due'], 3) }}</td>
                        <td class="text-center">{{ $row['useful_life_months'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="12" class="text-center text-muted py-4">{{ __('No fixed assets match these filters.') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="fw-bold">
                    <td colspan="4">{{ __('Total (excluding disposed)') }}</td>
                    <td class="text-end">{{ number_format($summary['cost'], 3) }}</td>
                    <td></td>
                    <td></td>
                    <td class="text-end">{{ number_format($summary['accumulated'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['net_book_value'], 3) }}</td>
                    <td></td>
                    <td class="text-end">{{ number_format($summary['pending_due'], 3) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endsection
