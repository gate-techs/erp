@extends('layouts/contentNavbarLayout')

@php
    $isCount = in_array($type, \Modules\Inventory\Models\StockDocument::COUNTS, true);
    $isIssue = $type === \Modules\Inventory\Models\StockDocument::TYPE_ISSUE;
    $isTransfer = $type === \Modules\Inventory\Models\StockDocument::TYPE_TRANSFER;
    $isOpening = $type === \Modules\Inventory\Models\StockDocument::TYPE_OPENING;
    $title = $document ? $typeLabels[$type] . ' ' . $document->number : __('New: :type', ['type' => $typeLabels[$type]]);
    $value = fn (string $field, $default = null) => old($field, $document ? $document->{$field} : $default);
    $formLines = old('lines', $document ? $document->lines->map(fn ($line) => [
        'item_id' => $line->item_id,
        'code' => $line->item->code,
        'name' => $line->item->name,
        'unit' => $line->item->unit?->name,
        'quantity' => $line->quantity === null ? null : (float) $line->quantity,
        'counted_quantity' => $line->counted_quantity === null ? null : (float) $line->counted_quantity,
        'unit_cost' => $line->unit_cost === null ? null : (float) $line->unit_cost,
        'expense_account_id' => $line->expense_account_id,
        'notes' => $line->notes,
    ])->all() : []);
    $formLines = is_array($formLines) ? array_values($formLines) : (json_decode((string) $formLines, true) ?: []);
@endphp

@section('title', $title . ' - ' . config('variables.templateName'))

@section('page-style')
<style>
    #stockLines th, #stockLines td { vertical-align: middle; }
    #stockLines .form-control { min-width: 95px; }
    #stockLines .js-account + .select2-container { min-width: 230px; }
    .stock-lines-scroll { max-height: 65vh; overflow: auto; }
    .stock-lines-scroll thead th { position: sticky; top: 0; z-index: 2; background: var(--bs-paper-bg, var(--bs-body-bg)); }
</style>
@endsection

@section('content')
<x-inventory::stock-header :title="$title" :icon="$isCount ? 'bx-list-check' : ($isTransfer ? 'bx-transfer' : 'bx-export')" :trail="[($isCount ? __('Stock Counts') : __('Issue and Transfer')) => route($screen . '.index')]">
    <a href="{{ $document ? route($screen . '.show', $document->id) : route($screen . '.index', ['entity_id' => $selectedEntity?->id]) }}" class="btn btn-outline-secondary"><i class="icon-base bx bx-arrow-back me-1"></i> {{ __('Back') }}</a>
</x-inventory::stock-header>

@if(!$selectedEntity)
    <div class="alert alert-info">{{ __('Please create an accounting entity first.') }}</div>
@else
<form method="POST" action="{{ $document ? route($screen . '.update', $document->id) : route($screen . '.store') }}" id="stockForm">
    @csrf
    @if($document) @method('PUT') @endif
    <input type="hidden" name="type" value="{{ $type }}">
    <input type="hidden" name="lines" id="linesField">

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <div class="row g-3">
                @if(!$document && $entities->count() > 1)
                    <div class="col-md-6 col-lg-3">
                        <label class="form-label fw-semibold" for="entity_id">{{ __('Accounting Entity') }}</label>
                        <select name="entity_id" id="entity_id" class="form-select select2" data-control="select2">
                            @foreach($entities as $entity)
                                <option value="{{ $entity->id }}" @selected($selectedEntity->id === $entity->id)>{{ $entity->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <input type="hidden" name="entity_id" id="entity_id" value="{{ $selectedEntity->id }}">
                @endif
                <div class="col-md-6 col-lg-3">
                    <label class="form-label fw-semibold" for="document_date">{{ __('Date') }} <span class="text-danger">*</span></label>
                    <input type="date" name="document_date" id="document_date" class="form-control" required value="{{ old('document_date', ($document?->document_date ?? now())->toDateString()) }}">
                </div>
                <div class="col-md-6 col-lg-3">
                    <label class="form-label fw-semibold" for="warehouse_id">{{ $isTransfer ? __('From Warehouse') : __('Warehouse') }} <span class="text-danger">*</span></label>
                    <select name="warehouse_id" id="warehouse_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('Choose the warehouse.') }}" required>
                        <option value="">{{ __('Choose the warehouse.') }}</option>
                        @foreach($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((int) $value('warehouse_id') === $warehouse->id)>{{ $warehouse->name }}</option>
                        @endforeach
                    </select>
                </div>
                @if($isTransfer)
                    <div class="col-md-6 col-lg-3">
                        <label class="form-label fw-semibold" for="to_warehouse_id">{{ __('To Warehouse') }} <span class="text-danger">*</span></label>
                        <select name="to_warehouse_id" id="to_warehouse_id" class="form-select select2" data-control="select2" data-placeholder="{{ __('Choose the receiving warehouse.') }}" required>
                            <option value="">{{ __('Choose the receiving warehouse.') }}</option>
                            @foreach($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected((int) $value('to_warehouse_id') === $warehouse->id)>{{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                @if($isIssue)
                    <div class="col-md-6 col-lg-3">
                        <label class="form-label fw-semibold" for="issue_reason_id">{{ __('Issue Reason') }}</label>
                        <select name="issue_reason_id" id="issue_reason_id" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('None') }}">
                            <option value="">{{ __('None') }}</option>
                            @foreach($reasons as $reason)
                                <option value="{{ $reason->id }}" @selected((int) $value('issue_reason_id') === $reason->id)>{{ $reason->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                @unless($isCount)
                    <div class="col-md-6 col-lg-3">
                        <label class="form-label fw-semibold" for="recipient">{{ __('Received By') }}</label>
                        <input type="text" name="recipient" id="recipient" class="form-control" maxlength="150" value="{{ $value('recipient') }}">
                    </div>
                @endunless
                @unless($isTransfer)
                    <div class="col-md-6 col-lg-3">
                        <label class="form-label fw-semibold" for="cost_center_id">{{ __('Cost Center (Optional)') }}</label>
                        <select name="cost_center_id" id="cost_center_id" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('Cost center of the warehouse') }}">
                            <option value="">{{ __('Cost center of the warehouse') }}</option>
                            @foreach($costCenters as $costCenter)
                                <option value="{{ $costCenter->id }}" @selected((int) $value('cost_center_id') === $costCenter->id)>{{ $costCenter->code }} — {{ $costCenter->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endunless
                <div class="col-md-12 col-lg-6">
                    <label class="form-label fw-semibold" for="notes">{{ __('Notes') }}</label>
                    <input type="text" name="notes" id="notes" class="form-control" maxlength="1000" value="{{ $value('notes') }}">
                </div>
                @if($isOpening)
                    <div class="col-12">
                        <div class="form-check">
                            <input type="hidden" name="makes_entry" value="0">
                            <input class="form-check-input" type="checkbox" name="makes_entry" id="makes_entry" value="1" @checked($value('makes_entry', false))>
                            <label class="form-check-label fw-semibold" for="makes_entry">{{ __('Make a journal entry for the opening count') }}</label>
                            <div class="form-text">{{ __('Leave it off when the books already have the value of this stock, or it would be counted twice.') }}</div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header border-bottom py-3">
            <div class="row g-2 align-items-center">
                <div class="col-12 col-lg-5">
                    <select id="itemPicker" class="form-select" disabled aria-label="{{ __('Add an item') }}"><option value="">{{ __('Choose the warehouse first') }}</option></select>
                </div>
                @if($isCount)
                    <div class="col-12 col-lg-7 d-flex flex-wrap gap-2 justify-content-lg-end">
                        <div style="min-width: 190px"><select id="categoryPicker" class="form-select" aria-label="{{ __('Item Category') }}"><option value="">{{ __('All Categories') }}</option></select></div>
                        <button type="button" class="btn btn-outline-primary" id="btnLoadItems" disabled><i class="icon-base bx bx-list-plus me-1"></i> {{ __('Load the items') }}</button>
                        <button type="button" class="btn btn-label-secondary" id="btnDownload" disabled><i class="icon-base bx bx-download me-1"></i> {{ __('Download') }}</button>
                        <button type="button" class="btn btn-label-secondary" id="btnUpload" disabled><i class="icon-base bx bx-upload me-1"></i> {{ __('Upload') }}</button>
                        <input type="file" id="sheetFile" accept=".xlsx,.xls,.csv" hidden>
                    </div>
                @endif
            </div>
            <div class="alert alert-danger mt-3 mb-0 d-none" id="linesErrors" role="alert"></div>
        </div>
        <div class="stock-lines-scroll">
            <table class="table table-sm mb-0" id="stockLines">
                <thead>
                    <tr>
                        <th style="width: 48px">#</th>
                        <th>{{ __('Item') }}</th>
                        <th>{{ __('Unit') }}</th>
                        <th class="text-end">{{ $isCount ? __('Recorded Stock') : __('Available') }}</th>
                        <th style="width: 130px">{{ $isCount ? __('Counted Quantity') : __('Quantity') }}</th>
                        @if($isCount)<th class="text-end">{{ __('Difference') }}</th>@endif
                        <th class="{{ $isCount ? '' : 'text-end' }}" style="width: 130px">{{ __('Unit Cost') }}</th>
                        <th class="text-end">{{ $isCount ? __('Value of the Difference') : __('Cost') }}</th>
                        @if($isIssue)<th>{{ __('Expense Account') }}</th>@endif
                        <th style="width: 170px">{{ __('Notes') }}</th>
                        <th style="width: 48px"></th>
                    </tr>
                </thead>
                <tbody></tbody>
                <tfoot class="fw-bold">
                    <tr>
                        <td colspan="{{ $isCount ? 7 : 6 }}">{{ __('Total') }} (<span id="linesCount">0</span>)</td>
                        <td class="text-end" id="linesTotal">0.000</td>
                        <td colspan="{{ $isIssue ? 3 : 2 }}"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        @if($isCount)
            <div class="card-footer border-top d-flex flex-wrap align-items-center gap-2 py-3">
                <button type="button" class="btn btn-sm btn-label-danger" id="btnRemoveUncounted">{{ __('Remove the items without a counted quantity') }}</button>
                <small class="text-muted">{{ __('The cost can be changed only for a surplus. A shortage leaves at the cost of the stock.') }}</small>
            </div>
        @else
            <div class="card-footer border-top py-3"><small class="text-muted">{{ __('The cost here is an estimate. Posting works it out from the stock at that time.') }}</small></div>
        @endif
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="{{ route($screen . '.index', ['entity_id' => $selectedEntity->id]) }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
        <button type="submit" class="btn btn-primary px-4"><i class="icon-base bx bx-save me-1"></i> {{ __('Save Draft') }}</button>
    </div>
</form>
@endif
@endsection

@section('page-script')
@php
    $urls = array_filter([
        'items' => route($screen . '.items'),
        'create' => route($screen . '.create', ['type' => $type]),
        'download' => $isCount ? route('inventory.counts.sheet.download') : null,
        'read' => $isCount ? route('inventory.counts.sheet.read') : null,
    ]);
    $texts = [
        'pick' => __('Add an item by its code or name'),
        'first' => __('Choose the warehouse first'),
        'all' => __('All Categories'),
        'remove' => __('Remove'),
        'counted' => __('Counted Quantity'),
        'quantity' => __('Quantity'),
        'cost' => __('Unit Cost'),
        'notes' => __('Notes'),
        'empty' => __('Add at least one item.'),
        'failed' => __('The items could not be loaded. Try again.'),
        'file' => __('The file could not be sent. Try again.'),
    ];
    $accountOptions = '<option value="">' . e(__('From the settings')) . '</option>';
    foreach ($accounts as $account) {
        $accountOptions .= '<option value="' . $account->id . '">' . e("[{$account->code}] {$account->name}") . '</option>';
    }
@endphp
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery;
    const form = document.getElementById('stockForm');
    if (!form) return;

    const isCount = @json($isCount), isIssue = @json($isIssue);
    const urls = @json($urls);
    const texts = @json($texts);
    const accountOptions = @json($accountOptions);
    const body = document.querySelector('#stockLines tbody');
    const picker = $('#itemPicker');
    const errors = document.getElementById('linesErrors');
    let items = new Map();

    const select2 = ($select, options = {}) => $select.select2({ theme: 'bootstrap-5', width: '100%', dir: document.documentElement.dir || 'ltr', ...options });
    const number = value => value === '' || value === null || value === undefined ? null : Number(value);
    const show = value => Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
    const rows = () => Array.from(body.rows);
    const field = (row, name) => row.querySelector('.js-' + name);

    function fail(messages) {
        errors.classList.toggle('d-none', !messages.length);
        errors.replaceChildren(...messages.map(message => { const line = document.createElement('div'); line.textContent = message; return line; }));
    }

    function refresh(row) {
        const item = items.get(Number(row.dataset.item));
        const stock = item ? item.quantity : 0;
        const cost = item ? item.cost : 0;
        field(row, 'stock').textContent = item ? show(stock) : '—';
        let amount;

        if (isCount) {
            const counted = number(field(row, 'quantity').value);
            const difference = counted === null ? null : counted - stock;
            const surplus = difference === null || difference >= 0;
            field(row, 'difference').textContent = difference === null ? '—' : show(difference);
            field(row, 'difference').className = 'js-difference text-end ' + (difference < 0 ? 'text-danger' : difference > 0 ? 'text-success' : '');
            const input = field(row, 'cost');
            input.placeholder = show(cost);
            input.disabled = !surplus;
            amount = difference === null ? 0 : difference * (surplus ? number(input.value) ?? cost : cost);
        } else {
            const quantity = number(field(row, 'quantity').value) || 0;
            field(row, 'quantity').classList.toggle('is-invalid', !!item && quantity > stock);
            field(row, 'cost').textContent = show(cost);
            amount = quantity * cost;
        }

        row.dataset.amount = amount;
        field(row, 'amount').textContent = show(amount);
    }

    function total() {
        rows().forEach((row, index) => { row.cells[0].textContent = index + 1; });
        document.getElementById('linesCount').textContent = body.rows.length;
        document.getElementById('linesTotal').textContent = show(rows().reduce((sum, row) => sum + Number(row.dataset.amount || 0), 0));
    }

    function add(line) {
        const item = items.get(Number(line.item_id)) || line;
        const row = document.createElement('tr');
        row.dataset.item = line.item_id;
        row.innerHTML = `
            <td class="text-muted"></td>
            <td><div class="fw-semibold js-name"></div><small class="text-muted font-monospace js-code"></small></td>
            <td class="js-unit"></td>
            <td class="text-end js-stock"></td>
            <td><input type="number" class="form-control form-control-sm text-end js-quantity" step="0.001" min="0"></td>
            ${isCount ? '<td class="text-end js-difference"></td><td><input type="number" class="form-control form-control-sm text-end js-cost" step="0.0001" min="0"></td>' : '<td class="text-end js-cost"></td>'}
            <td class="text-end js-amount"></td>
            ${isIssue ? `<td><select class="form-select form-select-sm js-account">${accountOptions}</select></td>` : ''}
            <td><input type="text" class="form-control form-control-sm js-notes" maxlength="255"></td>
            <td><button type="button" class="btn btn-sm btn-icon btn-text-danger js-remove"><i class="icon-base bx bx-trash"></i></button></td>`;
        field(row, 'name').textContent = item.name || '';
        field(row, 'code').textContent = item.code || '';
        field(row, 'unit').textContent = item.unit || '';
        const quantity = field(row, 'quantity');
        quantity.value = (isCount ? line.counted_quantity : line.quantity) ?? '';
        quantity.setAttribute('aria-label', isCount ? texts.counted : texts.quantity);
        field(row, 'notes').value = line.notes || '';
        field(row, 'notes').setAttribute('aria-label', texts.notes);
        field(row, 'remove').setAttribute('aria-label', texts.remove);
        if (isCount) {
            field(row, 'cost').value = line.unit_cost ?? '';
            field(row, 'cost').setAttribute('aria-label', texts.cost);
        }
        body.appendChild(row);
        if (isIssue) select2($(field(row, 'account')).val(String(line.expense_account_id || '')));
        refresh(row);
        return row;
    }

    const has = id => rows().some(row => Number(row.dataset.item) === Number(id));

    function lines() {
        return rows().map(row => ({
            item_id: Number(row.dataset.item),
            [isCount ? 'counted_quantity' : 'quantity']: number(field(row, 'quantity').value),
            ...(isCount ? { unit_cost: field(row, 'cost').disabled ? null : number(field(row, 'cost').value) } : {}),
            ...(isIssue ? { expense_account_id: number($(field(row, 'account')).val()) } : {}),
            notes: field(row, 'notes').value,
        }));
    }

    async function loadItems() {
        const warehouse = document.getElementById('warehouse_id').value;
        items = new Map();
        const controls = [picker[0], ...['btnLoadItems', 'btnDownload', 'btnUpload'].map(id => document.getElementById(id))].filter(Boolean);
        controls.forEach(control => { control.disabled = true; });
        fail([]);

        if (warehouse) {
            try {
                const response = await fetch(urls.items + '?' + new URLSearchParams({ entity_id: document.getElementById('entity_id').value, warehouse_id: warehouse }), { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error();
                const loaded = (await response.json()).items;
                // Another warehouse was chosen meanwhile
                if (document.getElementById('warehouse_id').value !== warehouse) return;
                items = new Map(loaded.map(item => [item.id, item]));
                controls.forEach(control => { control.disabled = false; });
            } catch (error) {
                fail([texts.failed]);
            }
        }

        picker.empty().append(new Option(warehouse ? texts.pick : texts.first, ''));
        items.forEach(item => {
            // Nothing to issue from an empty stock
            if (isCount || item.quantity > 0) picker.append(new Option(`${item.code} — ${item.name} (${show(item.quantity)})`, item.id));
        });
        select2(picker, { placeholder: warehouse ? texts.pick : texts.first });

        if (isCount) {
            const categories = new Map([...items.values()].filter(item => item.category_id).map(item => [item.category_id, item.category]));
            const category = $('#categoryPicker').empty().append(new Option(texts.all, ''));
            categories.forEach((name, id) => category.append(new Option(name, id)));
            select2(category);
        }

        rows().forEach(refresh);
        total();
    }

    body.addEventListener('input', event => {
        const row = event.target.closest('tr');
        if (row) { refresh(row); total(); }
    });
    body.addEventListener('click', event => {
        const button = event.target.closest('.js-remove');
        if (button) { button.closest('tr').remove(); total(); }
    });
    // Enter goes to the next quantity instead of saving
    body.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        const next = event.target.closest('tr').nextElementSibling;
        if (next && event.target.classList.contains('js-quantity')) field(next, 'quantity').select();
    });
    picker.on('select2:select', function () {
        const id = Number(this.value);
        if (id) {
            const row = isCount && has(id) ? rows().find(line => Number(line.dataset.item) === id) : add({ item_id: id });
            total();
            row.scrollIntoView({ block: 'nearest' });
            setTimeout(() => field(row, 'quantity').focus(), 50);
        }
        picker.val('').trigger('change.select2');
    });
    $('#warehouse_id').on('change', loadItems);
    $('#entity_id').filter('select').on('change', function () { location.href = urls.create + '&entity_id=' + this.value; });

    form.addEventListener('submit', event => {
        if (!body.rows.length) {
            event.preventDefault();
            fail([texts.empty]);
            errors.scrollIntoView({ block: 'center' });
            return;
        }
        document.getElementById('linesField').value = JSON.stringify(lines());
    });

    if (isCount) {
        document.getElementById('btnLoadItems').addEventListener('click', () => {
            const category = Number($('#categoryPicker').val());
            const present = new Set(rows().map(row => Number(row.dataset.item)));
            items.forEach(item => { if (!present.has(item.id) && (!category || item.category_id === category)) add({ item_id: item.id }); });
            total();
        });
        document.getElementById('btnRemoveUncounted').addEventListener('click', () => {
            rows().filter(row => field(row, 'quantity').value === '').forEach(row => row.remove());
            total();
        });

        const file = document.getElementById('sheetFile');
        const send = async (url, data) => {
            fail([]);
            data.append('_token', @json(csrf_token()));
            data.append('entity_id', document.getElementById('entity_id').value);
            data.append('warehouse_id', document.getElementById('warehouse_id').value);
            try {
                const response = await fetch(url, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
                if (response.ok) return response;
                const answer = await response.json().catch(() => ({}));
                fail(answer.errors ? Object.values(answer.errors).flat() : [texts.file]);
            } catch (error) {
                fail([texts.file]);
            }
            return null;
        };
        document.getElementById('btnDownload').addEventListener('click', async () => {
            const data = new FormData();
            data.append('lines', JSON.stringify(body.rows.length ? lines() : [...items.keys()].map(id => ({ item_id: id }))));
            const response = await send(urls.download, data);
            if (!response) return;
            const link = document.createElement('a');
            link.href = URL.createObjectURL(await response.blob());
            link.download = 'stock_count.xlsx';
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        });
        document.getElementById('btnUpload').addEventListener('click', () => file.click());
        file.addEventListener('change', async () => {
            if (!file.files.length) return;
            const data = new FormData();
            data.append('file', file.files[0]);
            file.value = '';
            const response = await send(urls.read, data);
            if (!response) return;
            // The lines of the file replace the lines of the form
            body.replaceChildren();
            (await response.json()).lines.forEach(add);
            total();
        });
    }

    @json($formLines).forEach(add);
    loadItems();
});
</script>
@endsection
