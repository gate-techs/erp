<style>
.statement-table { font-size: 12.5px; }
.statement-table th { font-size: 12px; padding: 0.5rem 0.65rem; }
.statement-table td { padding: 0.45rem 0.65rem; vertical-align: middle; }
.statement-table .is-folded { display: none; }
.statement-table .tree-toggle { width: 1.25rem; padding: 0; border: 0; background: none; color: inherit; line-height: 1; }
.statement-table .tree-toggle i { transition: transform 0.15s; transform: rotate(90deg); }
.statement-table .tree-toggle[aria-expanded="false"] i { transform: none; }
[dir="rtl"] .statement-table .tree-toggle[aria-expanded="false"] i { transform: rotate(180deg); }
.statement-table .tree-space { display: inline-block; width: 1.25rem; }
.statement-table .row-section td { background: #f8fafc; font-weight: 700; }
.statement-table .row-group td { font-weight: 600; }
.statement-table .row-total td { background: #eef2f7; font-weight: 700; border-top: 1px solid #94a3b8; }
.statement-table .row-final td { border-top: 2px solid #334155; border-bottom: 3px double #334155; }
.statement-table .is-previous { color: #64748b; }
.statement-table a:not(:hover) { text-decoration: none; }
/* The titles and the names of the accounts stay in view while the table scrolls in its box */
.statement-scroll { max-height: calc(100vh - 7rem); min-height: 20rem; overflow: auto; }
.statement-scroll .statement-table { border-collapse: separate; border-spacing: 0; }
.statement-scroll thead th { position: sticky; top: 0; z-index: 2; background: #f1f5f9; }
.statement-scroll .statement-name { position: sticky; inset-inline-start: 0; z-index: 1; background: #fff; min-width: 300px; max-width: 420px; }
.statement-scroll thead .statement-name { z-index: 3; background: #f1f5f9; }
</style>
@push('scripts')
    <script src="{{ asset('assets/js/statement-tree.js') }}?v={{ filemtime(public_path('assets/js/statement-tree.js')) }}" defer></script>
@endpush
