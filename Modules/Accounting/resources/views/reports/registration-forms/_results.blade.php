{{-- KPI summary card and standard DataTable-styled table of the registration forms. Loaded on its own when a filter changes (see report-live.js). --}}
@php
    use Modules\Accounting\Services\RegistrationFormsReportService as Report;

    $badges = ['full' => 'success', 'partial' => 'warning', 'none' => 'danger', 'exempt' => 'info', 'not_posted' => 'secondary', 'cancelled' => 'dark'];
    $numbers = ['money', 'percent'];
    $textColumns = count(array_filter($columns, fn ($column) => ! in_array($column[1], $numbers, true))) - 1;
    $sortIcon = fn (string $key) => $filters['sort'] !== $key ? 'bx-sort-alt-2 text-muted' : ($filters['direction'] === 'desc' ? 'bx-down-arrow-alt text-primary' : 'bx-up-arrow-alt text-primary');

    $formsCount = (int) $summary['forms'];
    $totalForms = (int) ($summary['total_forms'] ?? $formsCount);
    $netAmount = (float) $summary['net'];
    $paidAmount = (float) $summary['paid'];
    $remainingAmount = (float) $summary['remaining'];
    $discountAmount = (float) ($summary['discount'] ?? 0);

    $paidPct = $netAmount > 0 ? min(100, max(0, round(($paidAmount / $netAmount) * 100, 1))) : 0.0;
    $remainingPct = $netAmount > 0 ? min(100, max(0, round(($remainingAmount / $netAmount) * 100, 1))) : 0.0;

    $statusCounts = $summary['statuses'];
    $segments = [
        ['key' => 'full', 'label' => __('Paid in full'), 'short' => __('Paid in full'), 'color' => '#15803d', 'count' => (int) ($statusCounts['full'] ?? 0), 'always' => true],
        ['key' => 'partial', 'label' => __('Partial payment'), 'short' => __('Partial payment'), 'color' => '#a16207', 'count' => (int) ($statusCounts['partial'] ?? 0), 'always' => true],
        ['key' => 'none', 'label' => __('Unpaid'), 'short' => __('Unpaid'), 'color' => '#b91c1c', 'count' => (int) ($statusCounts['none'] ?? 0), 'always' => true],
        ['key' => 'exempt', 'label' => __('Exempt without dues'), 'short' => __('Exempt'), 'color' => '#0d6b8a', 'count' => (int) ($statusCounts['exempt'] ?? 0), 'always' => true],
        ['key' => 'not_posted', 'label' => __('Fees not posted yet'), 'short' => __('Not posted'), 'color' => '#4338ca', 'count' => (int) ($statusCounts['not_posted'] ?? 0), 'always' => false],
        ['key' => 'cancelled', 'label' => __('Cancelled'), 'short' => __('Cancelled'), 'color' => '#475569', 'count' => (int) ($statusCounts['cancelled'] ?? 0), 'always' => false],
    ];
    $segmentTotal = max(0, array_sum(array_column($segments, 'count')));
@endphp

<template data-live-search-result>@include('accounting::reports._search-result', ['result' => $filters['search'] !== '' ? ['count' => $summary['forms'], 'is_truncated' => false] : null])</template>

<!-- KPI Summary Card -->
<div class="card shadow-sm border-0 mb-4 rf-summary-card">
    <div class="card-body p-4">
        <!-- Top KPI Row -->
        <div class="row g-4 align-items-stretch rf-kpi-row">
            <!-- 1. Forms Count -->
            <div class="col-12 col-sm-6 col-xl-3 rf-kpi-col">
                <div class="d-flex flex-column justify-content-center h-100">
                    <div class="rf-kpi-hero" dir="ltr">{{ number_format($formsCount) }}</div>
                    <div class="text-muted small mt-1">
                        {{ __('forms shown of :total', ['total' => number_format($totalForms)]) }}
                    </div>
                </div>
            </div>

            <!-- 2. Total Due -->
            <div class="col-12 col-sm-6 col-xl-3 rf-kpi-col">
                <div class="d-flex flex-column justify-content-between h-100">
                    <div>
                        <div class="text-muted small fw-semibold mb-1">{{ __('Total due') }}</div>
                        <div class="rf-kpi-amount" style="color: #0d6b8a;" dir="ltr">{{ number_format($netAmount, 3) }}</div>
                        <div class="text-muted small mt-1">{{ __('Kuwaiti Dinar') }}</div>
                    </div>
                    <div class="rf-kpi-bar mt-3">
                        <div class="rf-kpi-bar-fill" style="width: {{ $netAmount > 0 ? 100 : 0 }}%; background-color: #0d6b8a;"></div>
                    </div>
                </div>
            </div>

            <!-- 3. Total Collected -->
            <div class="col-12 col-sm-6 col-xl-3 rf-kpi-col">
                <div class="d-flex flex-column justify-content-between h-100">
                    <div>
                        <div class="text-muted small fw-semibold mb-1">{{ __('Total collected') }}</div>
                        <div class="rf-kpi-amount" style="color: #15803d;" dir="ltr">{{ number_format($paidAmount, 3) }}</div>
                        <div class="text-muted small mt-1">{{ number_format($paidPct, 1) }}% {{ __('of amount due') }}</div>
                    </div>
                    <div class="rf-kpi-bar mt-3">
                        <div class="rf-kpi-bar-fill" style="width: {{ $paidPct }}%; background-color: #15803d;"></div>
                    </div>
                </div>
            </div>

            <!-- 4. Total Remaining -->
            <div class="col-12 col-sm-6 col-xl-3 rf-kpi-col">
                <div class="d-flex flex-column justify-content-between h-100">
                    <div>
                        <div class="text-muted small fw-semibold mb-1">{{ __('Total remaining') }}</div>
                        <div class="rf-kpi-amount" style="color: #b91c1c;" dir="ltr">{{ number_format($remainingAmount, 3) }}</div>
                        <div class="text-muted small mt-1">{{ number_format($remainingPct, 1) }}% {{ __('of amount due') }}</div>
                    </div>
                    <div class="rf-kpi-bar mt-3">
                        <div class="rf-kpi-bar-fill" style="width: {{ $remainingPct }}%; background-color: #b91c1c;"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Middle Stacked Distribution Bar -->
        <div class="mt-4">
            <div class="rf-dist-bar">
                @if($segmentTotal > 0)
                    @foreach($segments as $seg)
                        @if($seg['count'] > 0)
                            @php($pct = round(($seg['count'] / $segmentTotal) * 100, 1))
                            <div class="rf-dist-seg"
                                 style="width: {{ $pct }}%; background-color: {{ $seg['color'] }};"
                                 title="{{ $seg['label'] }}: {{ number_format($seg['count']) }} ({{ number_format($pct, 1) }}%)">
                                @if($pct >= 5)
                                    <span>{{ number_format($seg['count']) }}</span>
                                @endif
                            </div>
                        @endif
                    @endforeach
                @else
                    <div class="rf-dist-empty">{{ __('No forms to display') }}</div>
                @endif
            </div>

            <div class="d-flex flex-wrap align-items-center gap-3 mt-2 small">
                @foreach($segments as $seg)
                    @if($seg['always'] || $seg['count'] > 0)
                        @php($pct = $segmentTotal > 0 ? round(($seg['count'] / $segmentTotal) * 100, 1) : 0.0)
                        <div class="d-inline-flex align-items-center gap-1">
                            <span class="rf-legend-dot" style="background-color: {{ $seg['color'] }};"></span>
                            <span class="text-muted">{{ $seg['label'] }}</span>
                            <strong class="text-heading" dir="ltr">{{ number_format($seg['count']) }}</strong>
                            <span class="text-muted" dir="ltr">({{ number_format($pct, 1) }}%)</span>
                        </div>
                    @endif
                @endforeach
            </div>
        </div>

        <!-- Bottom Status Breakdown Row -->
        <div class="row g-3 mt-3 pt-3 border-top rf-breakdown-row">
            <div class="col-6 col-md-4 col-xl-2 rf-breakdown-col">
                <div class="text-muted small mb-1">{{ __('Unpaid') }}</div>
                <div class="rf-breakdown-val" style="color: #b91c1c;" dir="ltr">{{ number_format((int) ($statusCounts['none'] ?? 0)) }}</div>
            </div>
            <div class="col-6 col-md-4 col-xl-2 rf-breakdown-col">
                <div class="text-muted small mb-1">{{ __('Partial payment') }}</div>
                <div class="rf-breakdown-val" style="color: #a16207;" dir="ltr">{{ number_format((int) ($statusCounts['partial'] ?? 0)) }}</div>
            </div>
            <div class="col-6 col-md-4 col-xl-2 rf-breakdown-col">
                <div class="text-muted small mb-1">{{ __('Paid in full') }}</div>
                <div class="rf-breakdown-val" style="color: #15803d;" dir="ltr">{{ number_format((int) ($statusCounts['full'] ?? 0)) }}</div>
            </div>
            <div class="col-6 col-md-4 col-xl-2 rf-breakdown-col">
                <div class="text-muted small mb-1">{{ __('Exempt') }}</div>
                <div class="rf-breakdown-val" style="color: #0d6b8a;" dir="ltr">{{ number_format((int) ($statusCounts['exempt'] ?? 0)) }}</div>
            </div>
            <div class="col-6 col-md-4 col-xl-2 rf-breakdown-col">
                <div class="text-muted small mb-1">{{ __('Not posted') }}</div>
                <div class="rf-breakdown-val" style="color: #4338ca;" dir="ltr">{{ number_format((int) ($statusCounts['not_posted'] ?? 0)) }}</div>
            </div>
            <div class="col-6 col-md-4 col-xl-2 rf-breakdown-col">
                <div class="text-muted small mb-1">{{ __('Total discounts') }}</div>
                <div class="rf-breakdown-val" style="color: #b91c1c;" dir="ltr">{{ number_format($discountAmount, 3) }}</div>
            </div>
        </div>
    </div>
</div>

<!-- Standard ERP DataTable Card -->
<div class="card shadow-sm border-0">
    <div class="card-datatable">
        <div class="dt-container dt-bootstrap5">
            <!-- Standard DataTable Top Bar (Length Select + Search) -->
            <div class="row">
                <div class="col-auto">
                    <div class="dt-length">
                        <label>
                            <select id="rfPerPageSelect" class="form-select dt-input" data-live-per-page aria-label="{{ __('Entries per page') }}">
                                @foreach([10, 25, 50, 100, 200] as $size)
                                    <option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 50) === $size)>{{ $size }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                </div>
                <div class="col-auto">
                    <div class="dt-search">
                        <label>
                            <input type="search"
                                   class="form-control dt-input"
                                   data-live-dt-search
                                   value="{{ $filters['search'] }}"
                                   placeholder="{{ __('Student, form code, civil ID, parent or phone...') }}"
                                   aria-label="{{ __('Search') }}">
                        </label>
                    </div>
                </div>
            </div>

            <!-- Standard Single-Row DataTable -->
            <div class="table-responsive" data-live-scroll>
                <table class="table table-hover border-top dataTable align-middle w-100 text-nowrap mb-0" id="formsTable">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 48px;">#</th>
                            @foreach($columns as $key => $col)
                                @include('accounting::reports.registration-forms._title', ['key' => $key])
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr>
                                <td class="text-center text-muted">{{ $rows->firstItem() + $loop->index }}</td>
                                @foreach($columns as $key => [, $type])
                                    @if($type === 'status')
                                        <td class="text-center"><span class="badge bg-label-{{ $badges[$row[$key]] }}">{{ Report::display($row[$key], $type) }}</span></td>
                                    @elseif(in_array($type, $numbers, true))
                                        <td class="text-end {{ str_ends_with($key, '_remaining') && $row[$key] > 0 ? 'text-danger fw-semibold' : '' }}" style="font-variant-numeric: tabular-nums;" dir="ltr">{{ Report::display($row[$key], $type) }}</td>
                                    @else
                                        <td @if($type !== 'text') dir="ltr" @endif>{{ Report::display($row[$key], $type) }}</td>
                                    @endif
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($columns) + 1 }}" class="text-center py-5 text-muted">{{ __('No registration forms match the filters.') }}</td></tr>
                        @endforelse
                    </tbody>
                    @if($rows->isNotEmpty())
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="{{ $textColumns + 1 }}">{{ __('Total of all pages') }}</td>
                                @foreach($columns as $key => [, $type])
                                    @if(isset($totals[$key]))
                                        <td class="text-end" style="font-variant-numeric: tabular-nums;" dir="ltr">{{ Report::display($totals[$key], $type) }}</td>
                                    @endif
                                @endforeach
                                <td></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>

            <!-- Standard DataTable Footer -->
            @if($rows->total() > 0)
                <div class="row align-items-center justify-content-between px-4 py-3 border-top mx-0">
                    <div class="col-12 col-sm-auto px-0 mb-2 mb-sm-0">
                        <div class="dataTables_info text-muted small">
                            {{ __('Showing :from to :to of :total entries', [
                                'from'  => number_format($rows->firstItem()),
                                'to'    => number_format($rows->lastItem()),
                                'total' => number_format($rows->total()),
                            ]) }}
                        </div>
                    </div>
                    @if($rows->hasPages())
                        <div class="col-12 col-sm-auto px-0">
                            <div class="dataTables_paginate">{{ $rows->onEachSide(1)->links() }}</div>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
