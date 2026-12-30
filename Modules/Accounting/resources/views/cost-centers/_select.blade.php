{{--
    Cost center select of a form or a list filter.
    $costCenters  the cost centers to choose from
    $id, $name    of the field
    $selected     id of the chosen one
    $emptyLabel   text of no choice
--}}
<select name="{{ $name ?? 'cost_center_id' }}" id="{{ $id ?? 'cost_center_id' }}" class="form-select select2" data-control="select2"
        data-allow-clear="true" data-placeholder="{{ $emptyLabel ?? __('None') }}">
    <option value="">{{ $emptyLabel ?? __('None') }}</option>
    @foreach($costCenters as $costCenter)
        <option value="{{ $costCenter->id }}" @selected((int) ($selected ?? 0) === $costCenter->id)>{{ $costCenter->code }} — {{ $costCenter->name }}</option>
    @endforeach
</select>
