/**
 * Reports whose rows are a tree of accounts: <table data-tree> with data-depth on its rows.
 * Its groups fold, the buttons data-tree-level open it to a level (0 opens it all), and the amounts of a
 * statement open in the ledger: the address of data-ledger with data-query of the row and of the column.
 */
(function () {
  'use strict';

  const table = document.querySelector('table[data-tree]');
  if (!table) return;

  const rows = [...table.tBodies[0].rows].filter(row => row.dataset.depth !== undefined);
  const depthOf = row => Number(row.dataset.depth);
  const levels = document.querySelectorAll('[data-tree-level]');
  const search = document.getElementById('reportSearch');

  /** A row shows when every group above it is open. */
  function refresh() {
    let closedAt = Infinity;
    rows.forEach(row => {
      const depth = depthOf(row);
      if (depth <= closedAt) closedAt = Infinity;
      row.classList.toggle('is-folded', depth > closedAt);
      const toggle = row.querySelector('.tree-toggle');
      if (closedAt === Infinity && toggle?.getAttribute('aria-expanded') === 'false') closedAt = depth;
    });
  }

  function openTo(level) {
    rows.forEach(row => {
      row.querySelector('.tree-toggle')?.setAttribute('aria-expanded', !level || depthOf(row) < level - 1);
    });
    levels.forEach(button => button.classList.toggle('active', Number(button.dataset.treeLevel) === level));
    refresh();

    if (!levels.length) return;
    document.querySelectorAll('[data-report-print], [data-report-export]').forEach(link => {
      const url = new URL(link.href);
      url.searchParams.set('level', level);
      link.href = url.href;
    });
  }

  table.addEventListener('click', event => {
    const toggle = event.target.closest('.tree-toggle');
    if (!toggle) return;
    toggle.setAttribute('aria-expanded', toggle.getAttribute('aria-expanded') === 'false');
    refresh();
  });
  levels.forEach(button => button.addEventListener('click', () => openTo(Number(button.dataset.treeLevel))));

  // What is searched for may be inside a closed group
  search?.addEventListener('input', () => search.value.trim() && openTo(0));
  openTo(search?.value.trim() ? 0 : Number(table.dataset.openLevel));

  if (!table.dataset.ledger) return;
  const columns = [...table.tHead.rows[0].cells].map(cell => cell.dataset.query);
  rows.forEach(row => {
    if (!row.dataset.query) return;
    [...row.cells].forEach((cell, index) => {
      if (columns[index] === undefined || !/\d/.test(cell.textContent)) return;
      const url = new URL(table.dataset.ledger);
      [row.dataset.query, columns[index]].forEach(query =>
        new URLSearchParams(query).forEach((value, name) => url.searchParams.set(name, value))
      );
      const link = document.createElement('a');
      link.href = url.href;
      link.target = '_blank';
      link.className = 'text-reset';
      link.append(...cell.childNodes);
      cell.append(link);
    });
  });
})();
