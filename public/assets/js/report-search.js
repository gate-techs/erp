/**
 * Search box of the accounting reports (see the report-search component).
 *
 * "page"   filters the rows of the report as the user types; the printed page
 *          receives the same words and filters its own rows.
 * "server" goes with the filters of the report when their form is sent.
 */
(function () {
  'use strict';

  const PARAMETER = 'search';
  const box = document.querySelector('[data-report-search]');
  const printed = document.querySelector('[data-printed-search]');

  /** Same letters whatever the way they are written: hamza, ta marbuta, diacritics, Arabic digits, 1,000. */
  function normalize(text) {
    return text
      .toLowerCase()
      .replace(/[\u064B-\u0652\u0640,]/g, '')
      .replace(/[أإآ]/g, 'ا')
      .replace(/ة/g, 'ه')
      .replace(/ى/g, 'ي')
      .replace(/[٠-٩]/g, digit => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit))
      .replace(/\s+/g, ' ');
  }

  /** Filter over the rows of every table in the container; returns how many rows were found. */
  function tableFilter(container, noMatchText) {
    const tables = [...container.querySelectorAll('table:not([data-search-skip])')]
      .filter(table => table.tBodies.length)
      .map(table => ({
        body: table.tBodies[0],
        rows: [...table.tBodies[0].rows].map(row => ({ row, text: normalize(row.textContent) })),
        noMatch: null
      }));

    function noMatchRow(body) {
      const cell = document.createElement('td');
      cell.colSpan = 50;
      cell.style.cssText = 'text-align: center; padding: 1rem;';
      cell.textContent = noMatchText;

      const row = document.createElement('tr');
      row.append(cell);
      body.append(row);

      return row;
    }

    return function (search) {
      const words = normalize(search).split(' ').filter(Boolean);
      let total = 0;

      tables.forEach(table => {
        let found = 0;

        table.rows.forEach(({ row, text }) => {
          const matches = words.every(word => text.includes(word));
          row.hidden = !matches;
          if (matches) found++;
        });

        if (!found && words.length) table.noMatch ??= noMatchRow(table.body);
        if (table.noMatch) table.noMatch.hidden = found > 0 || !words.length;
        total += found;
      });

      return total;
    };
  }

  function initBox() {
    const input = box.querySelector('input');
    const clear = box.querySelector('[data-search-clear]');
    if (box.dataset.reportSearch === 'server') {
      clear.addEventListener('click', () => {
        input.value = '';
        input.form.requestSubmit();
      });
      return;
    }

    const result = box.querySelector('[data-search-result]');
    const filter = tableFilter(document.querySelector('.content-wrapper'), box.dataset.noMatch);

    function withSearch(address) {
      const url = new URL(address, location.href);
      const search = input.value.trim();
      search ? url.searchParams.set(PARAMETER, search) : url.searchParams.delete(PARAMETER);
      return url.href;
    }

    function apply() {
      const search = input.value.trim();
      const count = filter(search);

      clear.hidden = !search;
      result.textContent = search ? box.dataset.found.replace(':count', count.toLocaleString('en')) : '';
      history.replaceState(null, '', withSearch(location.href));
      document.querySelectorAll('[data-report-print]').forEach(link => (link.href = withSearch(link.href)));
    }

    let timer;
    input.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(apply, 200);
    });
    input.addEventListener('keydown', event => {
      if (event.key === 'Enter') event.preventDefault();
    });
    clear.addEventListener('click', () => {
      input.value = '';
      apply();
      input.focus();
    });

    if (input.value) apply();
  }

  if (box) initBox();
  if (printed) {
    tableFilter(document.querySelector('.report-content-body'), printed.dataset.noMatch)(printed.dataset.printedSearch);
  }
})();
