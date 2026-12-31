<style>
.cursor-pointer { cursor: pointer; }
.transition-transform { transition: transform 0.15s ease-in-out; }
.account-row,
.balance-row { background-color: #f8fafc; }
.account-row:hover { background-color: #f1f5f9; }
.account-row td,
.balance-row td { border-block: 1px solid #e2e8f0; font-weight: 600; }
.account-row.is-open .toggle-arrow { transform: rotate(90deg); }
[dir="rtl"] .account-row.is-open .toggle-arrow { transform: rotate(-90deg); }
#ledgerResults.is-loading { opacity: 0.5; pointer-events: none; }
.movement-row td { background-color: #ffffff; border-bottom: 1px solid #f1f5f9; }
.movement-row:hover td { background-color: #f8fafc !important; }
.line-desc { max-width: 320px; word-break: break-word; white-space: normal; }
/* The table scrolls in its own box, below the fixed navbar, so its titles and totals stay in view */
.ledger-scroll { max-height: calc(100vh - 7rem); min-height: 20rem; overflow: auto; }
/* With collapsed borders the rows show through a thin line above the fixed titles */
#ledgerTable { font-size: 12.5px; border-collapse: separate; border-spacing: 0; }
#ledgerTable th { padding: 0.55rem 0.5rem; font-weight: 600; font-size: 12px; white-space: nowrap; }
#ledgerTable td { padding: 0.45rem 0.5rem; vertical-align: middle; }
#ledgerTable thead th,
#ledgerTable tfoot td { position: sticky; z-index: 2; background-color: var(--bs-table-bg); }
#ledgerTable thead th { top: 0; box-shadow: 0 1px 0 #cbd5e1; }
#ledgerTable tfoot td { bottom: 0; padding-block: 0.9rem; box-shadow: 0 -2px 0 #334155; }
/* app.css gives every table cell its size with !important */
#ledgerTable .balance-cell { font-size: 15px !important; font-weight: 700; white-space: nowrap; }
#ledgerTable .balance-cell small { font-size: 12px !important; }
/* The balance stays in view when the columns are wider than the screen */
#ledgerTable .balance-title,
#ledgerTable .balance-cell { position: sticky; inset-inline-end: 0; }
#ledgerTable tbody .balance-cell { z-index: 1; background-color: #ffffff; }
#ledgerTable tbody .account-row .balance-cell,
#ledgerTable tbody .balance-row .balance-cell { background-color: #f8fafc; }
#ledgerTable .balance-title,
#ledgerTable tfoot .balance-cell { z-index: 3; }
#ledgerTable tfoot .balance-cell { font-size: 17px !important; }
#ledgerTable .movement-row a:not(:hover) { text-decoration: none; }
/* Columns menu */
.columns-menu { width: 18rem; max-height: 70vh; overflow: auto; }
.columns-menu li { display: flex; align-items: center; gap: 0.5rem; padding: 0.3rem 0.75rem; }
.columns-menu li.is-dragged { opacity: 0.4; }
.columns-menu .drag-handle { cursor: grab; color: #94a3b8; }
</style>
