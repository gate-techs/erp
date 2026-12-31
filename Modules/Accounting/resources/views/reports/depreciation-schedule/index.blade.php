@extends('layouts/contentNavbarLayout')

@section('title', __('Depreciation Schedule') . ' - ' . config('variables.templateName'))

@section('content')
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ __('Depreciation Schedule') }} @if($filters['period'])<span class="badge bg-label-primary fs-6">{{ $filters['period'] }}</span>@endif</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Depreciation Schedule') }}</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex align-items-center gap-2">
        @if($listsInstallments)
            <a href="{{ route('accounting.reports.depreciation-schedule', request()->except('period', 'asset_id', 'search')) }}" class="btn btn-label-secondary">
                <i class="bx bx-calendar me-1"></i> {{ __('All Months') }}
            </a>
        @endif
        @can('accounting.reports.export')
            <a href="{{ route('accounting.reports.depreciation-schedule.export', request()->query()) }}" class="btn btn-label-success" data-report-export>
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
        @endcan
        <x-accounting::report-print-button route="accounting.reports.depreciation-schedule.print" :templates="$printTemplates" orientation="landscape" />
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('accounting.reports.depreciation-schedule') }}">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Accounting Entity') }}</label>
                    <select name="entity_id" class="select2 form-select">
                        <option value="">{{ __('All Entities') }}</option>
                        @foreach($entities as $entity)
                            <option value="{{ $entity->id }}" @selected((string) request('entity_id') === (string) $entity->id)>{{ $entity->name }}</option>
                        @endforeach
                    </select>
                </div>

                @include('accounting::reports._fiscal-year-filter', ['wholeYear' => true])
                @include('accounting::reports._cost-center-field', ['columnClass' => 'col-12 col-sm-6 col-md-3'])
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Asset') }}</label>
                    <select name="asset_id" class="select2 form-select">
                        <option value="">{{ __('All Assets') }}</option>
                        @foreach($assetOptions as $asset)
                            <option value="{{ $asset->id }}" @selected((string) request('asset_id') === (string) $asset->id)>{{ $asset->asset_code }} - {{ $asset->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('From Date') }}</label>
                    <input type="text" name="from_date" class="form-control js-flatpickr-date" autocomplete="off" value="{{ $filters['from_date'] }}">
                </div>
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('To Date') }}</label>
                    <input type="text" name="to_date" class="form-control js-flatpickr-date" autocomplete="off" value="{{ $filters['to_date'] }}">
                </div>
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Status') }}</label>
                    <select name="status" class="select2 form-select">
                        <option value="all">{{ __('All') }}</option>
                        <option value="pending" @selected($filters['status'] === 'pending')>{{ __('Pending') }}</option>
                        <option value="draft" @selected($filters['status'] === 'draft')>{{ __('Draft') }}</option>
                        <option value="posted" @selected($filters['status'] === 'posted')>{{ __('Posted') }}</option>
                    </select>
                </div>

                {{-- The installments are a DataTable with a search of its own --}}
                @if($listsInstallments)
                    <div class="col-12 col-md-auto">
                        <button type="submit" class="btn btn-primary px-4">{{ __('Search') }}</button>
                    </div>
                @else
                    <x-accounting::report-search server submit :placeholder="__('Asset code or name, entry number, description... then Enter')" :result="$searchResult" />
                @endif
            </div>
        </form>
    </div>
</div>

@include('accounting::reports.depreciation-schedule.' . ($listsInstallments ? '_installments' : '_months'))
@endsection
