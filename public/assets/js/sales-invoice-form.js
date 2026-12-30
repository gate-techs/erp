/**
 * Form of a sales invoice (inventory::sales.form).
 *
 * A line is an item of the chosen warehouse, or a text with an income account when nothing leaves the stock.
 * The lines are sent as one JSON field.
 */
document.addEventListener('DOMContentLoaded', function () {
  'use strict';

  const $ = window.jQuery;
  const form = document.getElementById('saleForm');
  if (!form) return;

  const data = JSON.parse(document.getElementById('saleData').textContent);
  const find = id => document.getElementById(id);
  const body = document.querySelector('#saleLines tbody');
  const picker = $('#itemPicker');
  const isArabic = document.documentElement.lang === 'ar';
  const show = value => Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
  const field = (row, name) => row.querySelector('.js-' + name);
  const rows = () => [...body.rows];
  const select2 = ($select, options = {}) =>
    $select.select2({ theme: 'bootstrap-5', width: '100%', dir: document.documentElement.dir || 'ltr', ...options });

  let items = new Map();

  function fail(message) {
    find('linesErrors').classList.toggle('d-none', !message);
    find('linesErrors').textContent = message || '';
  }

  /** Money is counted in thousandths, as the server rounds it. */
  const totalOf = row => Math.round(Number(field(row, 'quantity').value || 0) * Number(field(row, 'price').value || 0) * 1000 + 1e-6);

  function refresh() {
    let total = 0;
    rows().forEach((row, index) => {
      const item = items.get(Number(row.dataset.item));
      const isMissing = Boolean(item) && Number(field(row, 'quantity').value) > item.quantity;
      row.cells[0].textContent = index + 1;
      field(row, 'stock').textContent = item ? show(item.quantity) : '—';
      field(row, 'quantity').classList.toggle('is-invalid', isMissing);
      field(row, 'total').textContent = show(totalOf(row) / 1000);
      total += totalOf(row);
    });
    find('linesTotal').textContent = show(total / 1000);
  }

  function add(line) {
    const item = items.get(Number(line.item_id)) || line;
    const row = document.createElement('tr');
    if (line.item_id) row.dataset.item = line.item_id;
    row.innerHTML = `
      <td class="text-muted"></td>
      <td>${line.item_id ? '<div class="fw-semibold js-name"></div><small class="text-muted font-monospace js-code"></small>' : '<input type="text" class="form-control form-control-sm js-description" maxlength="255" required>'}</td>
      <td class="js-unit"></td>
      <td class="text-end"><span dir="ltr" class="js-stock"></span></td>
      <td><input type="number" class="form-control form-control-sm text-end js-quantity" step="0.001" min="0.001" inputmode="decimal" required></td>
      <td><input type="number" class="form-control form-control-sm text-end js-price" step="0.001" min="0" inputmode="decimal" required></td>
      <td class="text-end"><span dir="ltr" class="js-total"></span></td>
      <td><select class="form-select form-select-sm js-account"></select></td>
      <td><button type="button" class="btn btn-sm btn-icon btn-text-danger js-remove"><i class="icon-base bx bx-trash"></i></button></td>`;

    if (line.item_id) {
      field(row, 'name').textContent = item.name || '';
      field(row, 'code').textContent = item.code || '';
    } else {
      field(row, 'description').value = line.description || '';
      field(row, 'description').placeholder = data.texts.description;
      field(row, 'description').setAttribute('aria-label', data.texts.description);
    }
    row.dataset.description = line.description || '';
    field(row, 'unit').textContent = item.unit || '';
    field(row, 'quantity').value = line.quantity ?? 1;
    field(row, 'price').value = line.unit_price ?? '';
    Object.entries({ quantity: 'quantity', price: 'price', account: 'account', remove: 'remove' }).forEach(([name, text]) =>
      field(row, name).setAttribute('aria-label', data.texts[text])
    );
    field(row, 'account').append(find('accountOptions').content.cloneNode(true));
    body.append(row);
    select2($(field(row, 'account')).val(String(line.income_account_id || '')));
    refresh();
    return row;
  }

  const number = value => (value === '' || value === null || value === undefined ? null : Number(value));
  const lines = () =>
    rows().map(row => ({
      item_id: number(row.dataset.item),
      description: field(row, 'description') ? field(row, 'description').value : row.dataset.description,
      // Kept for the form when the server sends it back
      name: field(row, 'name')?.textContent,
      code: field(row, 'code')?.textContent,
      unit: field(row, 'unit').textContent,
      quantity: number(field(row, 'quantity').value),
      unit_price: number(field(row, 'price').value),
      income_account_id: number($(field(row, 'account')).val())
    }));

  async function loadItems() {
    const warehouse = find('warehouse_id').value;
    items = new Map();
    picker.prop('disabled', true);
    find('emptyStock').classList.add('d-none');
    fail('');

    if (warehouse) {
      try {
        const response = await fetch(`${data.itemsUrl}?${new URLSearchParams({ entity_id: data.entityId, warehouse_id: warehouse })}`, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error(response.status);
        const loaded = (await response.json()).items;
        // Another warehouse was chosen meanwhile
        if (find('warehouse_id').value !== warehouse) return;
        items = new Map(loaded.map(item => [item.id, item]));
      } catch (error) {
        fail(data.texts.failed);
        return;
      }
    }

    // Nothing to sell from an empty stock
    const inStock = [...items.values()].filter(item => item.quantity > 0);
    picker.empty().append(new Option('', ''));
    inStock.forEach(item => picker.append(new Option(`${item.code} — ${item.name} (${show(item.quantity)})`, item.id)));
    picker.prop('disabled', !inStock.length);
    find('emptyStock').classList.toggle('d-none', !warehouse || inStock.length > 0);
    select2(picker, { placeholder: warehouse ? data.texts.pick : data.texts.first });
    refresh();
  }

  picker.on('select2:select', function () {
    const item = items.get(Number(this.value));
    if (item) {
      const row = add({ item_id: item.id, quantity: 1, unit_price: item.price, income_account_id: item.income_account_id });
      setTimeout(() => field(row, 'quantity').select(), 50);
    }
    picker.val('').trigger('change.select2');
  });
  find('btnFreeLine').addEventListener('click', () => field(add({}), 'description').focus());
  body.addEventListener('input', refresh);
  body.addEventListener('click', event => {
    const button = event.target.closest('.js-remove');
    if (!button) return;
    button.closest('tr').remove();
    refresh();
  });
  // Enter goes to the next line instead of saving
  body.addEventListener('keydown', event => {
    if (event.key !== 'Enter' || event.target.tagName !== 'INPUT') return;
    event.preventDefault();
    const next = event.target.closest('tr').nextElementSibling;
    if (next) field(next, 'quantity').select();
  });
  $('#warehouse_id').on('change', loadItems);
  $('#entity_id').on('change', function () {
    location.href = `${data.createUrl}?entity_id=${this.value}`;
  });

  select2($('#student_id'), {
    allowClear: true,
    placeholder: data.texts.student,
    minimumInputLength: 2,
    dropdownParent: $('#student_id').parent(),
    language: {
      inputTooShort: () => (isArabic ? 'اكتب حرفين على الأقل' : 'Type at least two letters'),
      noResults: () => (isArabic ? 'لا توجد نتائج' : 'No results found'),
      searching: () => (isArabic ? 'جاري البحث...' : 'Searching...'),
      errorLoading: () => (isArabic ? 'تعذر تحميل النتائج' : 'The results could not be loaded')
    },
    ajax: {
      url: data.studentsUrl,
      delay: 300,
      data: params => ({ q: params.term }),
      // select2 4.1.0 fails on results without an id of their own in the list
      processResults: result => ({ results: result.results.map(student => ({ ...student, _resultId: `student-${student.id}` })) })
    }
  });
  $('#student_id').on('select2:select', event => (find('customer_name').value = event.params.data.name));

  form.addEventListener('submit', event => {
    if (!body.rows.length) {
      event.preventDefault();
      fail(data.texts.empty);
      return;
    }
    find('linesField').value = JSON.stringify(lines());
    form.querySelector('[type="submit"]').disabled = true;
  });

  data.lines.forEach(add);
  loadItems();
});
