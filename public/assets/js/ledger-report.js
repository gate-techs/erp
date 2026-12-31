/**
 * General ledger and account statement: groups that open, the party filter and the columns menu.
 * The filters themselves apply through report-live.js.
 */
document.addEventListener('DOMContentLoaded', function () {
  'use strict';

  const $ = window.jQuery;
  const form = document.getElementById('filterForm');
  const results = document.getElementById('ledgerResults');
  const toggleAll = document.getElementById('btnToggleAll');
  const grouping = form.elements.group_by;
  let allOpen = false;

  function sendLayout(method, body) {
    const menu = document.querySelector('[data-columns-menu]');
    return fetch(menu.dataset.url, {
      method,
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
      },
      body: body && JSON.stringify(body)
    }).then(response => {
      if (!response.ok) throw new Error(response.status);
      return response.json();
    });
  }

  // ---- Groups ----
  function openAll(isOpen) {
    results.querySelectorAll('.account-row').forEach(row => row.classList.toggle('is-open', isOpen));
    if (results.querySelector('.account-row')) {
      results.querySelectorAll('.movement-row').forEach(row => row.classList.toggle('d-none', !isOpen));
    }
  }

  results.addEventListener('click', event => {
    const row = event.target.closest('.account-row');
    if (!row || event.target.closest('a')) return;

    const isOpen = row.classList.toggle('is-open');
    const rows = [...results.getElementsByClassName(row.dataset.target)];
    rows.forEach(line => line.classList.toggle('d-none', !isOpen));
    if (isOpen) loadGroup(row, rows[0]?.querySelector('[data-load-group]'));
  });

  // The lines of a long ledger come when their group is opened
  async function loadGroup(row, link) {
    if (!link || link.dataset.busy) return;

    const label = link.textContent;
    link.dataset.busy = '1';
    link.textContent = link.dataset.loading;

    try {
      const response = await fetch(link.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' });
      if (!response.ok || response.redirected) throw new Error(response.status);

      const loaded = new DOMParser().parseFromString(await response.text(), 'text/html');
      const lines = [...loaded.querySelectorAll('.movement-row')];
      lines.forEach(line => {
        line.className = `movement-row ${row.dataset.target}`;
        line.classList.toggle('d-none', !row.classList.contains('is-open'));
      });
      link.closest('tr').replaceWith(...lines);
    } catch (error) {
      // The link itself still opens the group
      delete link.dataset.busy;
      link.textContent = label;
    }
  }

  function setAllOpen(isOpen) {
    allOpen = isOpen;
    form.elements.expand.value = isOpen ? '1' : '';
    toggleAll.querySelector('span').textContent = isOpen ? toggleAll.dataset.collapse : toggleAll.dataset.expand;
    toggleAll.querySelector('i').className = `bx me-1 ${isOpen ? 'bx-collapse-vertical' : 'bx-expand-vertical'}`;
  }

  toggleAll.addEventListener('click', () => {
    setAllOpen(!allOpen);
    openAll(allOpen);
    if (allOpen && results.querySelector('[data-load-group]')) form.requestSubmit();
  });

  $(results).on('report:loaded', () => {
    if (allOpen) openAll(true);
  });

  $(grouping).on('change', () => {
    toggleAll.hidden = grouping.value === 'none';
    setAllOpen(false);
    sendLayout('PUT', { group_by: grouping.value }).catch(() => {});
  });

  // ---- Period buttons ("all" and "year" belong to the fiscal year field) ----
  $('#quickDateFilters button').on('click', function () {
    $(this).addClass('active').siblings().removeClass('active');

    const today = new Date();
    const format = date => [date.getFullYear(), date.getMonth() + 1, date.getDate()].map(part => String(part).padStart(2, '0')).join('-');
    const starts = {
      today,
      month: new Date(today.getFullYear(), today.getMonth(), 1),
      quarter: new Date(today.getFullYear(), Math.floor(today.getMonth() / 3) * 3, 1)
    };
    const start = starts[this.dataset.range];
    if (!start) return;

    form.elements.from_date.value = format(start);
    form.elements.to_date.value = format(today);
    form.requestSubmit();
  });

  // ---- Party ----
  const $party = $('#filter_party');
  const $type = $('#filter_party_type');

  // Looks like the other lists of the form, which resources/assets/vendor/libs/select2/select2.js makes
  const isArabic = document.documentElement.lang === 'ar';
  $party.select2({
    theme: 'bootstrap-5',
    dir: document.documentElement.dir || 'ltr',
    language: {
      noResults: () => (isArabic ? 'لا توجد نتائج' : 'No results found'),
      searching: () => (isArabic ? 'جاري البحث...' : 'Searching...'),
      loadingMore: () => (isArabic ? 'جاري تحميل المزيد...' : 'Loading more results...'),
      errorLoading: () => (isArabic ? 'تعذر تحميل النتائج' : 'The results could not be loaded')
    },
    width: '100%',
    allowClear: true,
    placeholder: $party.data('placeholder'),
    dropdownParent: $party.parent(),
    ajax: {
      url: $party.data('party-url'),
      delay: 300,
      data: params => ({
        q: params.term || '',
        page: params.page || 1,
        party_type: $type.val(),
        entity_id: form.elements.entity_id.value
      }),
      // select2 4.1.0 fails on results without an id of their own in the list
      processResults: data => ({
        ...data,
        results: data.results.map(party => ({ ...party, _resultId: `party-${party.id}` }))
      })
    }
  });

  // A party belongs to one type
  $type.on('change', () => $party.val(null).trigger('change.select2'));

  // ---- Accounts of one figure of another report ----
  const accountSet = form.querySelector('[data-account-set]');
  if (accountSet) {
    const drop = () => accountSet.remove();
    accountSet.querySelector('button').addEventListener('click', () => {
      drop();
      form.requestSubmit();
    });
    $('#filter_account_id').on('change', drop);
  }

  // ---- Columns ----
  const menu = document.querySelector('[data-columns-menu]');
  const list = menu.querySelector('ul');
  let dragged;
  let saving;

  function saveColumns() {
    clearTimeout(saving);
    saving = setTimeout(() => {
      const items = [...list.children];
      const layout = {
        columns: items.map(item => item.dataset.column),
        hidden: items.filter(item => !item.querySelector('input').checked).map(item => item.dataset.column)
      };
      sendLayout('PUT', layout)
        .then(() => $(form).trigger('report:reload'))
        .catch(() => alert(menu.dataset.error));
    }, 400);
  }

  list.addEventListener('change', event => {
    // A report without columns shows nothing
    if (!list.querySelector('input:checked')) event.target.checked = true;
    saveColumns();
  });

  list.addEventListener('click', event => {
    const button = event.target.closest('[data-move]');
    if (!button) return;

    const item = button.closest('li');
    const isUp = button.dataset.move === '-1';
    const other = isUp ? item.previousElementSibling : item.nextElementSibling;
    if (!other) return;

    isUp ? other.before(item) : other.after(item);
    button.focus();
    saveColumns();
  });

  list.addEventListener('dragstart', event => {
    dragged = event.target.closest('li');
    dragged.classList.add('is-dragged');
    event.dataTransfer.effectAllowed = 'move';
  });
  list.addEventListener('dragover', event => {
    const over = event.target.closest('li');
    if (!dragged || !over) return;

    event.preventDefault();
    if (over === dragged) return;
    const { top, height } = over.getBoundingClientRect();
    event.clientY < top + height / 2 ? over.before(dragged) : over.after(dragged);
  });
  list.addEventListener('dragend', () => {
    dragged.classList.remove('is-dragged');
    dragged = null;
    saveColumns();
  });

  menu.querySelector('[data-columns-reset]').addEventListener('click', () => {
    sendLayout('DELETE')
      .then(({ layout }) => {
        layout.columns.forEach(column => {
          const item = list.querySelector(`[data-column="${column}"]`);
          item.querySelector('input').checked = !layout.hidden.includes(column);
          list.append(item);
        });
        $(form).trigger('report:reload');
      })
      .catch(() => alert(menu.dataset.error));
  });
});
