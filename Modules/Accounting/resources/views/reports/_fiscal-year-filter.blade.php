{{--
    Fiscal year field of a report's filters form: fills the dates of the form and submits it.
    $wholeYear  the report looks ahead, so the open year is not cut at today
--}}
<div class="col-12 col-sm-6 col-md-3">
    <label class="form-label small fw-semibold text-heading mb-1" for="filter_fiscal_year_id">{{ app()->getLocale() === 'ar' ? 'السنة المالية' : __('Fiscal Year') }}</label>
    @include('accounting::fiscal-years._select', [
        'name' => 'fiscal_year_id',
        'entitySource' => 'form[method="GET"] select[name="entity_id"]',
        'selected' => request('fiscal_year_id'),
    ])

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const $year = window.jQuery('#filter_fiscal_year_id');
        const form = $year[0].form;

        function applyYear() {
            const { start = '', end: yearEnd = '' } = $year[0].selectedOptions[0].dataset;
            const today = @json(today()->toDateString());
            const isRunning = start <= today && yearEnd > today;
            const end = isRunning && !@json($wholeYear ?? false) ? today : yearEnd;
            const values = { from_date: start, to_date: end, as_of_date: end, as_of: end };

            Object.entries(values).forEach(([name, value]) => {
                const input = form.querySelector(`input[name="${name}"]`);
                if (input) input.value = value;
            });
        }

        $year.on('fiscal-year:removed', applyYear);
        $year.on('change', function () {
            applyYear();
            form.requestSubmit();
        });
    });
    </script>
</div>
