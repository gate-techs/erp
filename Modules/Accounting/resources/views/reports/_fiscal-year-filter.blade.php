@php
    $isAr = app()->getLocale() === 'ar';
    $selectedFy = (string) request('fiscal_year_id', '');
@endphp
<select id="filter_fiscal_year_id" class="form-select form-select-sm acc-fy-select" style="width: auto; min-width: 185px;" aria-label="{{ $isAr ? 'السنة المالية' : 'Fiscal Year' }}">
    <option value="">{{ $isAr ? '-- السنة المالية --' : '-- Fiscal Year --' }}</option>
    @foreach(($fiscalYears ?? collect()) as $fy)
        @php
            $fyName = $fy->translate(app()->getLocale())?->name
                ?? $fy->translate('ar')?->name
                ?? ($fy->start_date->format('Y') . ' - ' . $fy->end_date->format('Y'));
        @endphp
        <option value="{{ $fy->id }}"
                data-entity="{{ $fy->entity_id }}"
                data-start="{{ $fy->start_date->format('Y-m-d') }}"
                data-end="{{ $fy->end_date->format('Y-m-d') }}"
                @selected($selectedFy === (string) $fy->id)>
            {{ $fyName }}
        </option>
    @endforeach
</select>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const sel = document.getElementById('filter_fiscal_year_id');
    if (!sel || sel.dataset.fyBound) return;
    sel.dataset.fyBound = '1';

    const card = sel.closest('#filtersCard, .card') || document;
    const form = document.getElementById('filterForm') || card.querySelector('form[method="GET"]') || document.querySelector('form[method="GET"]');

    function ensureHiddenInput(val) {
        if (!form) return;
        let hidden = form.querySelector('input[name="fiscal_year_id"]');
        if (!hidden) {
            hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'fiscal_year_id';
            form.appendChild(hidden);
        }
        hidden.value = val || '';
    }

    ensureHiddenInput(sel.value);

    sel.addEventListener('change', function () {
        const opt = this.options[this.selectedIndex];
        const start = opt ? opt.dataset.start : '';
        const end = opt ? opt.dataset.end : '';

        ensureHiddenInput(this.value);

        if (form) {
            const fromInput = form.querySelector('input[name="from_date"]');
            const toInput = form.querySelector('input[name="to_date"]');
            const asOfDateInput = form.querySelector('input[name="as_of_date"]');
            const asOfInput = form.querySelector('input[name="as_of"]');

            if (start && end) {
                if (fromInput) fromInput.value = start;
                if (toInput) toInput.value = end;
                if (asOfDateInput) asOfDateInput.value = end;
                if (asOfInput) asOfInput.value = end;
            } else {
                if (fromInput) fromInput.value = '';
                if (toInput) toInput.value = '';
                if (asOfDateInput) asOfDateInput.value = '';
                if (asOfInput) asOfInput.value = '';
            }

            form.submit();
        }
    });

    const resetBtn = document.getElementById('btnResetFilters');
    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            sel.value = '';
            ensureHiddenInput('');
        });
    }
});
</script>
