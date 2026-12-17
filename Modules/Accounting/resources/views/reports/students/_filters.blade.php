@php
    $printRoute = 'accounting.reports.' . $report . '.print';
    $exportRoute = 'accounting.reports.' . $report . '.export';
    $query = request()->query();
@endphp

<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('accounting.reports.' . $report) }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-2">
                <label class="form-label small fw-semibold">{{ __('From') }}</label>
                <input type="date" name="from_date" class="form-control" value="{{ $filters['from_date'] }}">
            </div>
            <div class="col-12 col-md-2">
                <label class="form-label small fw-semibold">{{ __('To') }}</label>
                <input type="date" name="to_date" class="form-control" value="{{ $filters['to_date'] }}">
            </div>

            @if(!empty($branches))
                <div class="col-12 col-md-2">
                    <label class="form-label small fw-semibold">{{ __('Branch') }}</label>
                    <select name="branch_id" class="form-select">
                        <option value="">{{ __('All') }}</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch['id'] }}" @selected((int) $filters['branch_id'] === $branch['id'])>{{ $branch['name'] }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            @if(!empty($nurseries))
                <div class="col-12 col-md-2">
                    <label class="form-label small fw-semibold">{{ __('Nursery') }}</label>
                    <select name="nursery_id" class="form-select">
                        <option value="">{{ __('All') }}</option>
                        @foreach($nurseries as $nursery)
                            <option value="{{ $nursery['id'] }}" @selected((int) $filters['nursery_id'] === $nursery['id'])>{{ $nursery['name'] }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="col-12 col-md-2">
                <label class="form-label small fw-semibold">{{ __('Student ID') }}</label>
                <input type="number" name="student_id" class="form-control" value="{{ $filters['student_id'] }}">
            </div>

            <div class="col-12 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="icon-base bx bx-filter-alt me-1"></i>{{ __('Apply') }}
                </button>
            </div>

            @if(!empty($printTemplates) && $printTemplates->count() > 0)
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold">{{ __('Print template') }}</label>
                    <select name="template_id" class="form-select">
                        @foreach($printTemplates as $tpl)
                            <option value="{{ $tpl->id }}" @selected($defaultTemplate && $defaultTemplate->id === $tpl->id)>{{ $tpl->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </form>

        <div class="d-flex justify-content-end gap-2 mt-3">
            <a href="{{ route($printRoute, $query) }}" target="_blank" class="btn btn-outline-secondary btn-sm">
                <i class="icon-base bx bx-printer me-1"></i>{{ __('Print') }}
            </a>
            <a href="{{ route($exportRoute, $query) }}" class="btn btn-outline-success btn-sm">
                <i class="icon-base bx bx-file me-1"></i>{{ __('Excel') }}
            </a>
        </div>
    </div>
</div>

@if($unavailable)
    <div class="alert alert-warning d-flex align-items-start mb-4" role="alert">
        <i class="icon-base bx bx-error-circle me-2 font-20"></i>
        <div class="small">
            {{ __('The student and fee tables are not in this database yet, so this report has nothing to read.') }}
        </div>
    </div>
@endif
