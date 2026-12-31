{{--
    Filters card of a student report.
    $report         name of the report's routes
    $withoutPeriod  see _ledger-fields
--}}
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('accounting.reports.' . $report) }}" class="row g-3 align-items-end">
            @include('accounting::reports.students._ledger-fields')

            @isset($filters['balance_filter'])
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold" for="filter_balance_filter">{{ __('نطاق العرض') }}</label>
                    <select id="filter_balance_filter" name="balance_filter" class="form-select">
                        <option value="with_balance" @selected($filters['balance_filter'] === 'with_balance')>{{ __('الطلاب ذوي الأرصدة المتبقية فقط') }}</option>
                        <option value="all" @selected($filters['balance_filter'] === 'all')>{{ __('جميع الطلاب (بما فيهم الصفري)') }}</option>
                    </select>
                </div>
            @endisset

            <x-accounting::report-search submit />
        </form>

        <div class="d-flex justify-content-end gap-2 mt-3">
            @can('accounting.reports.export')
                <a href="{{ route('accounting.reports.' . $report . '.export', request()->query()) }}" class="btn btn-label-success">
                    <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
                </a>
            @endcan
            <x-accounting::report-print-button :route="'accounting.reports.' . $report . '.print'" :templates="$printTemplates" />
        </div>
    </div>
</div>
