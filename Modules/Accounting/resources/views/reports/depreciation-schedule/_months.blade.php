{{-- One row per month; a month opens its installments. --}}
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>{{ __('Month') }}</th>
                    <th class="text-center">{{ __('Installments') }}</th>
                    <th class="text-end">{{ __('Total Depreciation') }}</th>
                    <th class="text-end">{{ __('Posted') }}</th>
                    <th class="text-end">{{ __('Pending') }}</th>
                    <th class="text-end">{{ __('Draft') }}</th>
                    <th class="text-center">{{ __('Details') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($months as $month)
                    @php
                        $url = route('accounting.reports.depreciation-schedule', [...request()->query(), 'period' => $month->period_key]);
                    @endphp
                    <tr>
                        <td><a href="{{ $url }}" class="fw-semibold">{{ $month->period_key }}</a></td>
                        <td class="text-center">{{ number_format($month->lines_count) }}</td>
                        <td class="text-end fw-semibold">{{ number_format($month->total_amount, 3) }}</td>
                        <td class="text-end text-success">{{ number_format($month->posted_amount, 3) }}</td>
                        <td class="text-end text-warning">{{ number_format($month->pending_amount, 3) }}</td>
                        <td class="text-end">{{ number_format($month->draft_amount, 3) }}</td>
                        <td class="text-center">
                            <a href="{{ $url }}" class="btn btn-sm btn-label-primary text-nowrap"><i class="icon-base bx bx-list-ul me-1"></i>{{ __('View Details') }}</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">{{ __('No depreciation installments in this period.') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot class="table-light fw-bold">
                <tr>
                    <td>{{ __('Total') }}</td>
                    <td class="text-center">{{ number_format($summary['lines_count']) }}</td>
                    <td class="text-end">{{ number_format($summary['total_amount'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['posted_amount'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['pending_amount'], 3) }}</td>
                    <td class="text-end">{{ number_format($summary['draft_amount'], 3) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
