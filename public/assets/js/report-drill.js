/**
 * Amounts of a report that open what is behind them. A row or a cell gives the address in
 * data-drill; each amount in it becomes a real link, so it also opens in a new tab.
 */
(function () {
  'use strict';

  document.querySelectorAll('[data-drill]').forEach(owner => {
    const address = owner.dataset.drill;
    const cells = owner.matches('td') ? [owner] : [...owner.cells].filter(cell => cell.matches('.text-end:not([data-drill])'));
    if (!address) return;

    cells.forEach(cell => {
      const text = cell.textContent.trim();
      if (!/\d/.test(text) || text.endsWith('%') || cell.querySelector('a')) return;

      const link = document.createElement('a');
      link.href = address;
      link.target = '_blank';
      link.className = 'text-reset';
      link.append(...cell.childNodes);
      cell.append(link);
    });
  });
})();
