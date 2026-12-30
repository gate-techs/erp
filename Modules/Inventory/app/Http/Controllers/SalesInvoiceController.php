<?php

namespace Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Modules\Accounting\Enums\CostCenterStatus;
use Modules\Accounting\Services\CostCenterService;
use Modules\Accounting\Services\EntityService;
use Modules\Accounting\Services\NewReportsService;
use Modules\Accounting\Services\ReportPrintService;
use Modules\Accounting\Services\VoucherService;
use Modules\Inventory\Http\Requests\StoreSalesInvoiceRequest;
use Modules\Inventory\Models\SalesInvoice;
use Modules\Inventory\Services\InventorySettingService;
use Modules\Inventory\Services\SalesInvoiceService;
use Modules\Inventory\Services\StockService;

class SalesInvoiceController extends Controller
{
    public function __construct(
        protected SalesInvoiceService $service,
        protected StockService $stock,
        protected InventorySettingService $settings,
        protected EntityService $entities,
        protected CostCenterService $costCenters,
        protected NewReportsService $chrome,
        protected ReportPrintService $printing
    ) {}

    //------------------------------------------
    /** The page, or its results alone when a filter changes (report-live.js). */
    public function index(Request $request): Response
    {
        $request->validate(['from_date' => ['nullable', 'date'], 'to_date' => ['nullable', 'date'], 'search' => ['nullable', 'string', 'max:191']]);
        $data = $this->service->list($request->only([
            'entity_id', 'from_date', 'to_date', 'cost_center_id', 'income_account_id', 'payment', 'status', 'search',
        ]), $request->integer('page', 1));
        $data['rows']->withPath(route('inventory.sales.index'))->appends($request->except('page'));

        $view = $request->ajax()
            ? view('inventory::sales._results', $data)
            : view('inventory::sales.index', $this->chrome->withIndexChrome([
                ...$data,
                ...$this->service->filterOptions($data['filters']['entity_id']),
                'costCenters' => $this->costCenters->getAll(array_filter(['entity_id' => $data['filters']['entity_id']])),
            ]));

        return response($view)->header('Vary', 'X-Requested-With');
    }

    //------------------------------------------
    public function create(Request $request): View
    {
        return $this->form($request);
    }

    //------------------------------------------
    public function store(StoreSalesInvoiceRequest $request): RedirectResponse
    {
        return $this->save($request, null, (int) $request->validated('entity_id'));
    }

    //------------------------------------------
    public function show(int $id): View
    {
        $invoice = $this->service->find($id);
        $plan = $invoice->isDraft() ? $this->service->preview($invoice) : null;

        return view('inventory::sales.show', [
            'invoice' => $invoice,
            'plan' => $plan,
            'accounts' => $plan ? $this->settings->accountNames(array_column($plan['entry'], 'account_id')) : [],
            ...$this->printing->forIndex(),
        ]);
    }

    //------------------------------------------
    public function edit(Request $request, int $id): View|RedirectResponse
    {
        $invoice = $this->service->find($id);

        return $invoice->isDraft()
            ? $this->form($request, $invoice)
            : $this->to($id)->withErrors(['status' => __('This invoice is already posted, so it cannot be changed.')]);
    }

    //------------------------------------------
    public function update(StoreSalesInvoiceRequest $request, int $id): RedirectResponse
    {
        return $this->save($request, $id, $this->service->find($id)->entity_id);
    }

    //------------------------------------------
    public function post(Request $request, int $id): RedirectResponse
    {
        $this->service->post($id, $request->user()->id);

        return $this->to($id)->with('success', __('The invoice was posted: the stock and the books are updated.'));
    }

    //------------------------------------------
    public function cancel(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:255'],
        ], ['entry_date.*' => __('Enter the date.'), 'reason.*' => __('Write the reason.')]);

        $this->service->cancel($id, $data['entry_date'], $data['reason'], $request->user()->id);

        return $this->to($id)->with('success', __('The invoice was cancelled, and its items are back in the stock.'));
    }

    //------------------------------------------
    public function destroy(int $id): RedirectResponse
    {
        $this->service->deleteDraft($id);

        return redirect()->route('inventory.sales.index')->with('success', __('The draft was deleted.'));
    }

    //------------------------------------------
    public function print(Request $request, int $id): View
    {
        return view('inventory::sales.print', [
            'invoice' => $this->service->find($id),
            ...$this->printing->forPrint($request->integer('template_id') ?: null),
        ]);
    }

    //------------------------------------------
    /** The items of a warehouse with their prices, for the form. */
    public function items(Request $request): JsonResponse
    {
        $data = $request->validate(['entity_id' => ['required', 'integer'], 'warehouse_id' => ['required', 'integer']]);

        return response()->json(['items' => $this->service->items((int) $data['entity_id'], (int) $data['warehouse_id'])]);
    }

    //------------------------------------------
    public function students(Request $request, VoucherService $vouchers): JsonResponse
    {
        $search = trim((string) $request->input('q'));

        return response()->json(mb_strlen($search) < 2 ? ['results' => []] : $vouchers->searchStudents($search));
    }

    //------------------------------------------
    protected function save(StoreSalesInvoiceRequest $request, ?int $id, int $entityId): RedirectResponse
    {
        $invoice = $this->service->saveDraft($id, $entityId, $request->validated(), $request->user()->id);

        return $this->to($invoice->id)->with('success', __('The draft was saved. Review it, then post it.'));
    }

    //------------------------------------------
    protected function form(Request $request, ?SalesInvoice $invoice = null): View
    {
        $entities = $invoice ? collect([$invoice->entity]) : $this->entities->getAllEntities()->sortBy('id')->values();
        $entity = $entities->firstWhere('id', $request->integer('entity_id')) ?? $entities->first();

        return view('inventory::sales.form', [
            'invoice' => $invoice,
            'entities' => $entities,
            'entity' => $entity,
            'warehouses' => $entity ? $this->stock->warehouses($entity->id, [$invoice?->warehouse_id]) : collect(),
            'costCenters' => $entity ? $this->costCenters->getAll(['entity_id' => $entity->id, 'status' => CostCenterStatus::ACTIVE->value]) : collect(),
            'accounts' => $entity ? $this->settings->accounts($entity->id) : collect(),
        ]);
    }

    //------------------------------------------
    protected function to(int $id): RedirectResponse
    {
        return redirect()->route('inventory.sales.show', $id);
    }
}
