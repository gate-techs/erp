{{--
    Page of a ledger report: its buttons, its filters and its results.
    $report  general-ledger or account-statement
    $title, $filtersTitle
--}}
@php($groupings = ['account' => __('By account'), 'entry' => __('By entry'), 'party' => __('By party'), 'cost_center' => __('By cost center'), 'none' => __('Without grouping (all movements)')])
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ $title }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="javascript:void(0);">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item active">{{ $title }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
        <button type="button" id="btnToggleAll" class="btn btn-outline-secondary" data-expand="{{ __('Expand All') }}" data-collapse="{{ __('Collapse All') }}" @if($filters['group_by'] === 'none') hidden @endif>
            <i class="bx bx-expand-vertical me-1"></i> <span>{{ __('Expand All') }}</span>
        </button>

        @include('accounting::reports.ledger._columns-menu')

        @can('accounting.reports.export')
            <a href="{{ route("accounting.reports.{$report}.export", request()->all()) }}" class="btn btn-label-success" data-report-export>
                <i class="bx bx-export me-1"></i> {{ __('Export Excel') }}
            </a>
        @endcan

        <x-accounting::report-print-button :route="'accounting.reports.' . $report . '.print'" :templates="$printTemplates" orientation="landscape" />
    </div>
</div>

<div class="card shadow-sm border-0 mb-4" id="filtersCard">
    <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
        <h6 class="fw-bold mb-0 text-heading">{{ $filtersTitle }}
            <span class="spinner-border spinner-border-sm text-primary ms-2" role="status" data-live-loading hidden><span class="visually-hidden">{{ __('Loading...') }}</span></span>
        </h6>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="btn-group btn-group-sm" role="group" id="quickDateFilters" aria-label="{{ __('Time Periods') }}">
                @foreach(['all' => __('All'), 'today' => __('Today'), 'month' => __('This Month'), 'quarter' => __('This Quarter'), 'year' => __('This Year')] as $range => $label)
                    <button type="button" class="btn btn-outline-secondary" data-range="{{ $range }}">{{ $label }}</button>
                @endforeach
            </div>
            <a href="{{ route("accounting.reports.{$report}") }}" class="btn btn-label-secondary btn-sm shadow-xs">{{ __('Reset') }}</a>
        </div>
    </div>

    <form method="GET" action="{{ route("accounting.reports.{$report}") }}" id="filterForm"
          data-live-report="#ledgerResults" data-error="{{ __('The report could not be loaded. Check the connection and try again.') }}">
        <div class="card-body pt-3 pb-3">
            {{-- Filled by "Expand All", to load the lines of every group --}}
            <input type="hidden" name="expand" value="">

            <div class="row g-3">
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_entity_id">{{ __('Accounting Entity') }}</label>
                    <select id="filter_entity_id" name="entity_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('All Entities') }}" data-allow-clear="true">
                        <option value="">{{ __('All Entities') }}</option>
                        @foreach($filterOptions['entities'] as $entity)
                            <option value="{{ $entity->id }}" @selected((string) request('entity_id') === (string) $entity->id)>{{ $entity->name }} ({{ $entity->code }})</option>
                        @endforeach
                    </select>
                </div>

                @include('accounting::reports._fiscal-year-filter')

                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_account_id">{{ __('Account') }}</label>
                    <select id="filter_account_id" name="account_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('All Accounts') }}" data-allow-clear="true">
                        <option value="">{{ __('All Accounts') }}</option>
                        @foreach($filterOptions['accounts'] as $account)
                            <option value="{{ $account->id }}" @selected($filters['account_id'] === $account->id)>{{ $account->code }} - {{ $account->name }}@if($account->is_group) ({{ __('Main account') }})@endif</option>
                        @endforeach
                    </select>
                    @if($filters['account_set'])
                        <div class="badge bg-label-primary mt-2" data-account-set>
                            <input type="hidden" name="account_set" value="{{ $filters['account_set'] }}">
                            {{ __('Accounts of') }}: {{ __('account_set.' . $filters['account_set']) }}
                            <button type="button" class="btn-close btn-xs ms-1" aria-label="{{ __('Show all accounts') }}"></button>
                        </div>
                    @endif
                </div>

                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_group_by">{{ __('Grouping') }}</label>
                    <select id="filter_group_by" name="group_by" class="form-select select2" data-control="select2">
                        @foreach($groupings as $value => $label)
                            <option value="{{ $value }}" @selected($filters['group_by'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_party_type">{{ __('Party type') }}</label>
                    <select id="filter_party_type" name="party_type" class="form-select select2" data-control="select2" data-placeholder="{{ __('All types') }}" data-allow-clear="true">
                        <option value="">{{ __('All types') }}</option>
                        @foreach($partyTypes as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['party_type'] ?? \Modules\Accounting\Support\LedgerParty::type((string) $filters['party'])) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_party">{{ __('Party') }}</label>
                    <select id="filter_party" name="party" class="form-select" data-party-url="{{ route('accounting.reports.ledger.parties') }}" data-placeholder="{{ __('Student, supplier or employee name...') }}">
                        <option value=""></option>
                        @if($filters['party'])
                            <option value="{{ $filters['party'] }}" selected>{{ $partyName ?? $filters['party'] }}</option>
                        @endif
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_journal_id">{{ __('Journal') }}</label>
                    <select id="filter_journal_id" name="journal_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('All Journals') }}" data-allow-clear="true">
                        <option value="">{{ __('All Journals') }}</option>
                        @foreach($filterOptions['journals'] as $journal)
                            <option value="{{ $journal->id }}" @selected($filters['journal_id'] === $journal->id)>{{ $journal->code }} - {{ $journal->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_cost_center_id">{{ __('Cost Center') }}</label>
                    <select id="filter_cost_center_id" name="cost_center_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('All Centers') }}" data-allow-clear="true">
                        <option value="">{{ __('All Centers') }}</option>
                        <option value="none" @selected($filters['cost_center_id'] === 'none')>{{ __('Without a cost center') }}</option>
                        @foreach($filterOptions['costCenters'] as $center)
                            <option value="{{ $center->id }}" @selected($filters['cost_center_id'] === $center->id)>{{ $center->code }} - {{ $center->name }}</option>
                        @endforeach
                    </select>
                </div>


                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_from_date">{{ __('From Date') }}</label>
                    <input type="text" name="from_date" id="filter_from_date" class="form-control js-flatpickr-date js-filter-date" value="{{ $filters['from_date'] }}" placeholder="YYYY-MM-DD" autocomplete="off">
                </div>

                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-1" for="filter_to_date">{{ __('To Date') }}</label>
                    <input type="text" name="to_date" id="filter_to_date" class="form-control js-flatpickr-date js-filter-date" value="{{ $filters['to_date'] }}" placeholder="YYYY-MM-DD" autocomplete="off">
                </div>

                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label fw-semibold text-heading small mb-2 d-block">{{ __('Entry Status') }}</label>
                    <div class="form-check form-switch pt-1">
                        <input type="hidden" name="status" value="all">
                        <input class="form-check-input cursor-pointer" type="checkbox" name="status" id="filter_status" value="posted" @checked($filters['status'] === 'posted')>
                        <label class="form-check-label fw-semibold text-heading small cursor-pointer" for="filter_status">{{ __('Posted Only (Approved)') }}</label>
                    </div>
                </div>

                <x-accounting::report-search server :result="$search_result" :placeholder="__('Entry number, description, reference, amount...')" />
            </div>
        </div>
    </form>
</div>

<div id="ledgerResults">
    @include("accounting::reports.{$report}._results")
</div>
