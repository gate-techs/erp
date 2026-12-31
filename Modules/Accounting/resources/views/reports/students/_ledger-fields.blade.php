{{--
    Fields every student report is filtered by.
    $withoutPeriod  the report is a balance as of one date, so it has no "from" date
--}}
<div class="col-12 col-sm-6 col-md-3">
    <label class="form-label small fw-semibold" for="filter_entity_id">{{ __('Accounting Entity') }}</label>
    <select id="filter_entity_id" name="entity_id" class="select2 form-select">
        <option value="">{{ __('All Entities') }}</option>
        @foreach($entities as $entity)
            <option value="{{ $entity->id }}" @selected($filters['entity_id'] === $entity->id)>{{ $entity->name }}</option>
        @endforeach
    </select>
</div>

@include('accounting::reports._fiscal-year-filter')
@include('accounting::reports._cost-center-field', ['columnClass' => 'col-12 col-sm-6 col-md-3'])

@empty($withoutPeriod)
    <div class="col-12 col-sm-6 col-md-3">
        <label class="form-label small fw-semibold" for="filter_from_date">{{ __('From Date') }}</label>
        <input type="text" name="from_date" id="filter_from_date" class="form-control js-flatpickr-date" autocomplete="off" value="{{ $filters['from_date'] }}">
    </div>
@endempty

<div class="col-12 col-sm-6 col-md-3">
    <label class="form-label small fw-semibold" for="filter_to_date">{{ __('To Date') }}</label>
    <input type="text" name="to_date" id="filter_to_date" class="form-control js-flatpickr-date" autocomplete="off" value="{{ $filters['to_date'] }}">
</div>

<div class="col-12 col-sm-6 col-md-3">
    <label class="form-label small fw-semibold" for="filter_student">{{ __('Student code or name') }}</label>
    <input type="text" name="student" id="filter_student" class="form-control" placeholder="S00111" value="{{ $filters['student'] }}">
</div>
