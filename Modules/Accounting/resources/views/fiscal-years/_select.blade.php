{{--
    Fiscal year filter. The years are listed under the name of their entity, because two entities can have a year of the same name.
    It follows the entity select of the page: a chosen entity leaves its own years only, and a chosen year selects its entity.
    When a new entity removes the chosen year, the open year of that entity takes its place and the select fires "fiscal-year:removed".
    "All years" is the value "all". The period buttons data-range="all" and data-range="year" choose it and the open year.
    $fiscalYears  given by AccountingServiceProvider
    $entitySource selector of the entity select
    $selected     id of the chosen year
    $name         name of the field, when the form sends it
    $class        extra classes
--}}
@php
    $locale = app()->getLocale();
    $yearLabel = $locale === 'ar' ? 'السنة المالية' : 'Fiscal Year';
@endphp
<select id="filter_fiscal_year_id" @isset($name) name="{{ $name }}" @endisset class="select2 form-select {{ $class ?? '' }}" aria-label="{{ $yearLabel }}" data-entity-select="{{ $entitySource }}">
    <option value="">-- {{ $yearLabel }} --</option>
    <option value="all" @selected(($selected ?? '') === 'all')>{{ $locale === 'ar' ? 'كل السنوات المالية' : 'All fiscal years' }}</option>
    @foreach($fiscalYears->sortBy('entity_id')->groupBy('entity_id') as $entityId => $years)
        @php
            $entity = $years->first()->entity;
            $openYear = \Modules\Accounting\Services\FiscalYearService::currentAmong($years);
        @endphp
        <optgroup label="{{ $entity?->translate($locale)?->name ?? $entity?->translate('ar')?->name ?? $entity?->code }}" data-entity="{{ $entityId }}">
            @foreach($years as $year)
                <option value="{{ $year->id }}"
                        data-start="{{ $year->start_date->format('Y-m-d') }}"
                        data-end="{{ $year->end_date->format('Y-m-d') }}"
                        @if($openYear?->id === $year->id) data-open @endif
                        @selected((string) ($selected ?? '') === (string) $year->id)>
                    {{ $year->translate($locale)?->name ?? $year->translate('ar')?->name ?? $year->start_date->format('Y') . ' - ' . $year->end_date->format('Y') }}
                </option>
            @endforeach
        </optgroup>
    @endforeach
</select>

<script>
// Runs before the scripts of the page, so they find the year and the entity already matching.
document.addEventListener('DOMContentLoaded', function () {
    const $year = window.jQuery('#filter_fiscal_year_id');
    const $entity = window.jQuery($year.data('entity-select'));
    const groups = $year.children('optgroup').toArray();

    /** Open year of the entity, or of the first one that has it. */
    function openYear() {
        return $year.find('option[data-open]').first().val() || '';
    }

    function showYearsOfEntity() {
        const entityId = String($entity.val() || '');
        const chosen = $year.val();

        groups.forEach(group => group.remove());
        $year.append(groups.filter(group => !entityId || group.dataset.entity === entityId)).val(chosen);

        if ($year.val() !== chosen) {
            $year.val(openYear()).trigger('fiscal-year:removed');
        }
        $year.trigger('change.select2');
    }

    $entity.on('change', showYearsOfEntity);

    $year.on('change', function () {
        const group = this.selectedOptions[0].closest('optgroup');

        if (group && String($entity.val() || '') !== group.dataset.entity) {
            $entity.val(group.dataset.entity).trigger('change.select2');
            showYearsOfEntity();
        }
    });

    // Before the handlers of the page: a year is a fiscal year here, not a calendar one
    document.addEventListener('click', function (event) {
        const range = event.target.closest('[data-range]')?.dataset.range;
        const value = { all: 'all', year: openYear() }[range];
        if (!value) return;

        event.stopPropagation();
        $year.val(value).trigger('change.select2').trigger('change');
    }, true);

    showYearsOfEntity();
});
</script>
