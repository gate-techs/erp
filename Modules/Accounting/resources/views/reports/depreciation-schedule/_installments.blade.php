{{-- Installments of one month or of one asset, read from the server a page at a time. --}}
<div class="card">
    <div class="card-datatable table-responsive">
        <table id="installmentsTable" class="table table-hover border-top w-100">
            <thead>
                <tr>
                    <th>{{ __('Date') }}</th>
                    <th>{{ __('Asset Code') }}</th>
                    <th>{{ __('Asset Name') }}</th>
                    <th>{{ __('Installment') }}</th>
                    <th>{{ __('Depreciation Amount') }}</th>
                    <th>{{ __('Accumulated After') }}</th>
                    <th>{{ __('Net Book Value After') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Journal Entry') }}</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const table = window.jQuery('#installmentsTable').DataTable({
        processing: true,
        serverSide: true,
        search: { search: @json((string) request('search')) },
        searchDelay: 400,
        pageLength: 25,
        lengthMenu: [[25, 50, 100], [25, 50, 100]],
        pagingType: 'simple_numbers',
        ajax: @json(route('accounting.reports.depreciation-schedule.data', request()->except('search'))),
        columns: [
            { data: 'depreciation_date', name: 'depreciation_date', className: 'text-nowrap' },
            { data: 'asset_code', name: 'assets.asset_code', className: 'fw-semibold text-nowrap' },
            { data: 'asset_name', name: 'assets.name' },
            { data: 'period_number', name: 'period_number' },
            { data: 'amount', name: 'amount' },
            { data: 'accumulated_after', name: 'accumulated_after' },
            { data: 'net_book_value_after', name: 'net_book_value_after' },
            { data: 'status', name: 'status' },
            { data: 'entry_number', name: 'entries.entry_number', defaultContent: '—' },
        ],
        order: [[0, 'asc'], [1, 'asc']],
    });

    // The printed page and the exported file follow the search of the table
    table.on('search.dt', function () {
        document.querySelectorAll('[data-report-print], [data-report-export]').forEach(link => {
            const url = new URL(link.href);
            url.searchParams.set('search', table.search());
            link.href = url.href;
        });
    });
});
</script>
@endsection
