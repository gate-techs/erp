@extends('layouts/contentNavbarLayout')

@section('title', __('Item Card and Stock Movement') . ' - ' . config('variables.templateName'))

@section('content')
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('Item Card and Stock Movement') }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Item Card') }}</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex align-items-center gap-2">
        @can('accounting.reports.export')
            <a href="{{ route('accounting.reports.item-card.export', request()->all()) }}" class="btn btn-label-success">
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
        @endcan
        @can('accounting.reports.print')
            <a href="{{ route('accounting.reports.item-card.print', request()->all()) }}" target="_blank" class="btn btn-primary">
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
        <form method="GET" action="{{ route('accounting.reports.item-card') }}">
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
                    <label class="form-label small fw-semibold">{{ __('Item') }}</label>
                    <select name="item_id" class="form-select">
                        <option value="">{{ __('All Items') }}</option>
                        @foreach($itemOptions as $item)
                            <option value="{{ $item->id }}" @selected((string) request('item_id') === (string) $item->id)>{{ $item->code }} - {{ $item->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2">
                    <label class="form-label small fw-semibold">{{ __('Warehouse') }}</label>
                    <select name="warehouse_id" class="form-select">
                        <option value="">{{ __('All Warehouses') }}</option>
                        @foreach($warehouseOptions as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((string) request('warehouse_id') === (string) $warehouse->id)>{{ $warehouse->name }}</option>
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
            </div>
            <div class="mt-3">
                <button type="submit" class="btn btn-primary"><i class="bx bx-search me-1"></i> {{ __('Search') }}</button>
            </div>
        </form>
    </div>
</div>

<div class="alert alert-info small">
    {{ __('An item has a difference until its warehouse has an opening count: the purchases of the old system are here, but what was used of them is not.') }}
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0">{{ __('Stock Summary') }}</h5></div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead>
                <tr>
                    <th>{{ __('Item Code') }}</th>
                    <th>{{ __('Item Name') }}</th>
                    <th class="text-end">{{ __('Opening Balance') }}</th>
                    <th class="text-end">{{ __('In') }}</th>
                    <th class="text-end">{{ __('Out') }}</th>
                    <th class="text-end">{{ __('Closing Balance') }}</th>
                    <th class="text-end">{{ __('In Value') }}</th>
                    <th class="text-end">{{ __('Average Price') }}</th>
                    <th class="text-end">{{ __('Recorded Stock') }}</th>
                    <th class="text-end">{{ __('Difference') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td class="font-monospace small">{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td class="text-end">{{ number_format($row['opening_qty'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['in_qty'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['out_qty'], 3) }}</td>
                        <td class="text-end fw-semibold">{{ number_format($row['closing_qty'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['in_amount'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['average_price'], 3) }}</td>
                        <td class="text-end">{{ $row['recorded_qty'] === null ? '—' : number_format($row['recorded_qty'], 3) }}</td>
                        <td class="text-end {{ abs((float) $row['difference']) > 0.0001 ? 'text-danger fw-semibold' : '' }}">{{ $row['difference'] === null ? '—' : number_format($row['difference'], 3) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-4">{{ __('No items match these filters.') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="fw-bold">
                    <td colspan="2">{{ __('Total') }}</td>
                    <td class="text-end">{{ number_format($summary['opening_qty'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['in_qty'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['out_qty'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['closing_qty'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['in_amount'], 3) }}</td>
                    <td></td>
                    <td></td>
                    <td class="text-end">{{ number_format($summary['difference'], 3) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0">{{ __('Movements') }} ({{ $filters['from_date'] }} - {{ $filters['to_date'] }})</h5></div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead>
                <tr>
                    <th>{{ __('Item Code') }}</th>
                    <th>{{ __('Date') }}</th>
                    <th>{{ __('Document') }}</th>
                    <th>{{ __('Details') }}</th>
                    <th class="text-end">{{ __('In') }}</th>
                    <th class="text-end">{{ __('Out') }}</th>
                    <th class="text-end">{{ __('Unit Price') }}</th>
                    <th class="text-end">{{ __('Amount') }}</th>
                    <th class="text-end">{{ __('Balance') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($movements as $row)
                    <tr>
                        <td class="font-monospace small">{{ $row['item_code'] }}</td>
                        <td>{{ $row['date'] }}</td>
                        <td class="font-monospace small">{{ $row['document'] }}</td>
                        <td>{{ $row['party'] }}</td>
                        <td class="text-end">{{ number_format($row['in_qty'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['out_qty'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['unit_price'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['amount'], 3) }}</td>
                        <td class="text-end">{{ number_format($row['balance_qty'], 3) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">{{ __('No stock movements in this period.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
