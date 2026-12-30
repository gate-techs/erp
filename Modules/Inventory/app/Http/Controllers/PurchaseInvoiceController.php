<?php

namespace Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\Entity;
use Modules\Inventory\Models\Item;
use Modules\Inventory\Models\PurchaseInvoice;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Services\PurchaseInvoiceService;
use Yajra\DataTables\Facades\DataTables;

class PurchaseInvoiceController extends Controller
{
    public function __construct(
        protected PurchaseInvoiceService $service
    ) {}

    public function index(Request $request): View
    {
        $entities = Entity::with('translations')->orderBy('id')->get();
        $selectedEntityId = $request->filled('entity_id') ? (int) $request->get('entity_id') : $entities->first()?->id;
        $selectedEntity = $selectedEntityId ? $entities->firstWhere('id', $selectedEntityId) : $entities->first();

        $suppliers = $selectedEntity
            ? Supplier::where('entity_id', $selectedEntity->id)->orderBy('name')->get()
            : collect();

        return view('inventory::purchases.index', compact('entities', 'selectedEntity', 'suppliers'));
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->service->getDataTableQuery($request->only(['entity_id', 'supplier_id', 'payment_type', 'payment_status', 'status']))
            ->with(['supplier', 'warehouse.translations']);

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->filterColumn('invoice_info', function ($q, $keyword) {
                $q->where(function ($sub) use ($keyword) {
                    $sub->where('inventory_purchase_invoices.invoice_number', 'like', "%{$keyword}%")
                        ->orWhere('inventory_purchase_invoices.supplier_invoice_number', 'like', "%{$keyword}%")
                        ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', "%{$keyword}%"));
                });
            })
            ->orderColumn('invoice_info', fn ($q, $order) => $q->orderBy('inventory_purchase_invoices.invoice_number', $order))
            ->addColumn('invoice_info', function (PurchaseInvoice $inv) {
                $showUrl = route('inventory.purchases.show', $inv->id);
                $ref = $inv->supplier_invoice_number
                    ? '<small class="text-muted d-block">' . e(__('Ref')) . ': ' . e($inv->supplier_invoice_number) . '</small>'
                    : '';

                return '<a href="' . e($showUrl) . '" class="fw-bold font-monospace text-primary">' . e($inv->invoice_number) . '</a>' . $ref;
            })
            ->addColumn('supplier_name', fn (PurchaseInvoice $inv) => e($inv->supplier?->name ?? ($inv->payment_type === 'cash' ? __('Cash Supplier') : '—')))
            ->editColumn('invoice_date', fn (PurchaseInvoice $inv) => $inv->invoice_date?->format('Y-m-d') ?? '—')
            ->addColumn('payment_type_badge', function (PurchaseInvoice $inv) {
                return $inv->payment_type === 'cash'
                    ? '<span class="badge bg-label-info">' . e(__('Cash')) . '</span>'
                    : '<span class="badge bg-label-primary">' . e(__('Credit Payment')) . '</span>';
            })
            ->editColumn('total_amount', fn (PurchaseInvoice $inv) => '<span class="fw-bold">' . number_format((float) $inv->total_amount, 3) . '</span>')
            ->editColumn('paid_amount', fn (PurchaseInvoice $inv) => '<span class="text-success">' . number_format((float) $inv->paid_amount, 3) . '</span>')
            ->addColumn('remaining_amount', function (PurchaseInvoice $inv) {
                if ($inv->isDraft()) {
                    return '—';
                }
                $rem = $inv->remaining_amount;
                $cls = $rem > 0 ? 'text-danger fw-bold' : 'text-muted';
                return '<span class="' . $cls . '">' . number_format($rem, 3) . '</span>';
            })
            ->addColumn('payment_status_badge', function (PurchaseInvoice $inv) {
                if ($inv->isDraft()) {
                    return '<span class="badge bg-label-dark">' . e(__('Draft')) . '</span>';
                }
                $map = [
                    'paid' => ['bg-label-success', __('Paid')],
                    'partial' => ['bg-label-warning', __('Partially Paid')],
                    'unpaid' => ['bg-label-danger', __('Unpaid')],
                ];
                [$cls, $lbl] = $map[$inv->payment_status] ?? ['bg-label-secondary', $inv->payment_status];
                return '<span class="badge ' . $cls . '">' . e($lbl) . '</span>';
            })
            ->addColumn('actions', function (PurchaseInvoice $inv) {
                $showUrl = route('inventory.purchases.show', $inv->id);
                return '<a href="' . e($showUrl) . '" class="btn btn-sm btn-outline-primary"><i class="icon-base bx bx-show me-1"></i>' . e(__('Details')) . '</a>'
                    . ($inv->isDraft() && auth()->user()->can('inventory.purchases.create')
                        ? ' <a href="' . e(route('inventory.purchases.edit', $inv->id)) . '" class="btn btn-sm btn-icon btn-outline-secondary" title="' . e(__('Edit')) . '" aria-label="' . e(__('Edit')) . '"><i class="icon-base bx bx-edit-alt"></i></a>'
                        : '');
            })
            ->rawColumns(['invoice_info', 'payment_type_badge', 'total_amount', 'paid_amount', 'remaining_amount', 'payment_status_badge', 'actions'])
            ->make(true);
    }

    public function create(Request $request): View
    {
        return $this->form((int) $request->get('entity_id'));
    }

    /** The form of a new invoice, or of a draft. */
    private function form(int $entityId, ?PurchaseInvoice $invoice = null): View
    {
        $entities = Entity::with('translations')->orderBy('id')->get();
        $selectedEntity = $entities->firstWhere('id', $entityId) ?? $entities->first();

        $suppliers = collect();
        $warehouses = collect();
        // A draft keeps an item or a supplier that was stopped after it was saved
        $items = Item::with(['translations', 'unit.translations'])
            ->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $invoice?->items->pluck('item_id')->filter() ?? []))
            ->orderBy('code')->get();
        $expenseAccounts = collect();
        $cashAccounts = collect();
        $costCenters = collect();
        $postingAccounts = collect();
        $accountDefaults = ['assets' => [], 'items' => [], 'categories' => [], 'itemCategory' => [], 'warehouses' => [], 'debit' => ['credit' => null, 'cash' => null], 'credit' => ['credit' => null, 'cash' => null]];

        if ($selectedEntity) {
            $suppliers = Supplier::where('entity_id', $selectedEntity->id)
                ->where(fn ($q) => $q->active()->orWhere('id', $invoice?->supplier_id))
                ->orderBy('name')->get();
            $warehouses = Warehouse::with('translations')
                ->where(fn ($q) => $q->where('entity_id', $selectedEntity->id)->orWhereNull('entity_id'))
                ->orderBy('id')
                ->get();

            $accounts = Account::with('translations')
                ->where('entity_id', $selectedEntity->id)
                ->posting()
                ->active()
                ->orderBy('code')
                ->get();

            $expenseAccounts = $accounts->filter(fn ($a) => $a->account_type === AccountType::EXPENSE)->values();
            $cashAccounts = $accounts->filter(fn ($a) => $a->account_type === AccountType::ASSET && str_starts_with((string) $a->code, '1101'))->values();
            if ($cashAccounts->isEmpty()) {
                $cashAccounts = $accounts->filter(fn ($a) => $a->account_type === AccountType::ASSET)->values();
            }

            $costCenters = CostCenter::with('translations')
                ->where('entity_id', $selectedEntity->id)
                ->active()
                ->orderBy('code')
                ->get();

            // Every posting account can be picked on a line; defaults come from item → category → warehouse → posting rule.
            $postingAccounts = $accounts;
            $accountDefaults = array_merge($accountDefaults, $this->service->defaultLineAccounts($selectedEntity->id));
            $rules = app(\Modules\Accounting\Services\PostingRuleService::class);
            foreach (['credit' => \Modules\Accounting\Services\PostingRuleService::RULE_PURCHASE_CREDIT, 'cash' => \Modules\Accounting\Services\PostingRuleService::RULE_PURCHASE_CASH] as $type => $key) {
                $rule = $rules->getRule($selectedEntity->id, $key);
                $accountDefaults['debit'][$type] = $rule?->debit_account_id;
                $accountDefaults['credit'][$type] = $rule?->credit_account_id;
            }
        }

        $suggestedNumber = $invoice?->invoice_number ?? ($selectedEntity ? $this->service->generateNextNumber($selectedEntity->id) : 'PUR-' . now()->format('Y') . '-0001');

        return view('inventory::purchases.create', compact(
            'invoice',
            'entities',
            'selectedEntity',
            'suppliers',
            'warehouses',
            'items',
            'expenseAccounts',
            'cashAccounts',
            'costCenters',
            'postingAccounts',
            'accountDefaults',
            'suggestedNumber'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $entityId = (int) $request->validate(['entity_id' => ['required', 'integer', 'exists:entities,id']])['entity_id'];
        $validated = $this->validated($request, $entityId);

        try {
            $invoice = $this->service->saveDraft(null, ['entity_id' => $entityId] + $validated, $validated['items'], auth()->id());

            return redirect()
                ->route('inventory.purchases.show', $invoice->id)
                ->with('success', __('The invoice was saved as a draft. Post it when it is ready.'));
        } catch (ValidationException $e) {
            return redirect()
                ->route('inventory.purchases.create', ['entity_id' => $entityId])
                ->withErrors($e->errors())
                ->withInput();
        }
    }

    public function edit(PurchaseInvoice $purchase): View|RedirectResponse
    {
        if (!$purchase->isDraft()) {
            return redirect()
                ->route('inventory.purchases.show', $purchase->id)
                ->withErrors(['status' => __('This invoice is already posted, so it cannot be changed.')]);
        }

        return $this->form($purchase->entity_id, $purchase->load('items'));
    }

    public function update(Request $request, PurchaseInvoice $purchase): RedirectResponse
    {
        $validated = $this->validated($request, $purchase->entity_id, $purchase);

        try {
            $this->service->saveDraft($purchase, $validated, $validated['items'], auth()->id());

            return redirect()
                ->route('inventory.purchases.show', $purchase->id)
                ->with('success', __('The invoice was saved as a draft. Post it when it is ready.'));
        } catch (ValidationException $e) {
            return redirect()
                ->route('inventory.purchases.edit', $purchase->id)
                ->withErrors($e->errors())
                ->withInput();
        }
    }

    public function post(PurchaseInvoice $purchase): RedirectResponse
    {
        $redirect = redirect()->route('inventory.purchases.show', $purchase->id);

        try {
            $this->service->post($purchase, auth()->id());

            return $redirect->with('success', __('The invoice was posted.'));
        } catch (ValidationException $e) {
            return $redirect->withErrors($e->errors());
        }
    }

    public function destroy(PurchaseInvoice $purchase): RedirectResponse
    {
        try {
            $this->service->deleteDraft($purchase);

            return redirect()
                ->route('inventory.purchases.index', ['entity_id' => $purchase->entity_id])
                ->with('success', __('The draft invoice was deleted.'));
        } catch (ValidationException $e) {
            return redirect()->route('inventory.purchases.show', $purchase->id)->withErrors($e->errors());
        }
    }

    private function validated(Request $request, int $entityId, ?PurchaseInvoice $invoice = null): array
    {
        return $request->validate([
            'supplier_id' => [
                'nullable',
                'required_if:payment_type,credit',
                'integer',
                Rule::exists('inventory_suppliers', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'cost_center_id' => [
                'nullable',
                'integer',
                Rule::exists('accounting_cost_centers', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'invoice_number' => [
                'nullable',
                'string',
                'max:60',
                Rule::unique('inventory_purchase_invoices', 'invoice_number')->where(fn ($q) => $q->where('entity_id', $entityId))->ignore($invoice?->id),
            ],
            'supplier_invoice_number' => ['nullable', 'string', 'max:100'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'payment_type' => ['required', Rule::in(['credit', 'cash'])],
            'payment_account_id' => [
                'nullable',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'credit_account_id' => [
                'nullable',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.expense_account_id' => [
                'nullable',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'items.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'items.*.warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);
    }

    public function show(PurchaseInvoice $purchase): View
    {
        $purchase = $this->service->findWithDetails($purchase->id);

        $cashAccounts = Account::with('translations')
            ->where('entity_id', $purchase->entity_id)
            ->where('account_type', AccountType::ASSET->value)
            ->posting()
            ->active()
            ->orderBy('code')
            ->get();

        return view('inventory::purchases.show', compact('purchase', 'cashAccounts'));
    }

    public function pay(Request $request, PurchaseInvoice $purchase): RedirectResponse
    {
        $validated = $request->validate([
            'payment_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.001'],
            'payment_account_id' => [
                'nullable',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $purchase->entity_id)),
            ],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->service->registerPayment($purchase, $validated, auth()->id());

            return redirect()
                ->route('inventory.purchases.show', $purchase->id)
                ->with('success', __('Supplier payment recorded and journal entry generated successfully.'));
        } catch (ValidationException $e) {
            return redirect()
                ->route('inventory.purchases.show', $purchase->id)
                ->withErrors($e->errors());
        }
    }
}
