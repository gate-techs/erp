<?php

namespace Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Accounting\Enums\CostCenterStatus;
use Modules\Accounting\Services\CostCenterService;
use Modules\Accounting\Services\EntityService;
use Modules\Accounting\Services\FiscalYearService;
use Modules\Accounting\Services\ReportPrintService;
use Modules\Inventory\Models\StockDocument;
use Modules\Inventory\Services\InventorySettingService;
use Modules\Inventory\Services\StockDocumentService;
use Modules\Inventory\Services\StockService;
use Yajra\DataTables\Facades\DataTables;

/** The screens of stock documents. Each screen has its own types, routes and permissions. */
abstract class StockDocumentController extends Controller
{
    /** Types of the screen; the first is the default of a new document. */
    protected const TYPES = [];

    /** Prefix of the route names and of the permissions. */
    protected const SCREEN = '';

    public function __construct(
        protected StockDocumentService $service,
        protected StockService $stockService,
        protected InventorySettingService $settings,
        protected FiscalYearService $fiscalYears,
        protected ReportPrintService $printing,
        protected EntityService $entityService,
        protected CostCenterService $costCenters
    ) {}

    //------------------------------------------
    public function index(Request $request): View
    {
        [$entities, $selectedEntity] = $this->entities($request);
        $year = $this->fiscalYears->openYear($selectedEntity?->id);

        return view('inventory::stock.index', $this->screen() + [
            'entities' => $entities,
            'selectedEntity' => $selectedEntity,
            'warehouses' => $selectedEntity ? $this->stockService->warehouses($selectedEntity->id) : collect(),
            'fromDate' => $year?->start_date->toDateString(),
            'toDate' => $year?->end_date->toDateString(),
        ]);
    }

    //------------------------------------------
    public function data(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'entity_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(static::TYPES)],
            'status' => ['nullable', Rule::in([StockDocument::STATUS_DRAFT, StockDocument::STATUS_POSTED])],
            'warehouse_id' => ['nullable', 'integer'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date'],
        ]);
        $user = $request->user();

        return DataTables::eloquent($this->service->getDataTableQuery(static::TYPES, $filters))
            ->filterColumn('number', fn ($q, $keyword) => $q->where(fn ($either) => $either
                ->where('number', 'like', "%{$keyword}%")
                ->orWhere('recipient', 'like', "%{$keyword}%")
                ->orWhere('notes', 'like', "%{$keyword}%")))
            ->editColumn('number', fn (StockDocument $row) => '<a href="' . e(route(static::SCREEN . '.show', $row->id)) . '" class="fw-bold font-monospace">' . e($row->number) . '</a>')
            ->editColumn('document_date', fn (StockDocument $row) => $row->document_date->format('Y-m-d'))
            ->addColumn('type_label', fn (StockDocument $row) => e($row->type_label))
            ->addColumn('warehouse', fn (StockDocument $row) => e($row->warehouse?->name) . ($row->toWarehouse ? ' <i class="bx bx-left-arrow-alt text-muted"></i> ' . e($row->toWarehouse->name) : ''))
            ->addColumn('details', fn (StockDocument $row) => e(implode(' — ', array_filter([$row->issueReason?->name, $row->costCenter?->name, $row->recipient]))) ?: '—')
            ->editColumn('total_amount', fn (StockDocument $row) => $row->isDraft() ? '—' : number_format((float) $row->total_amount, 3))
            ->addColumn('status_badge', fn (StockDocument $row) => '<span class="badge bg-label-' . ($row->isDraft() ? 'dark">' . e(__('Draft')) : 'success">' . e(__('Posted'))) . '</span>')
            ->addColumn('actions', fn (StockDocument $row) => '<div class="d-inline-flex gap-1">'
                . '<a href="' . e(route(static::SCREEN . '.show', $row->id)) . '" class="btn btn-sm btn-outline-primary"><i class="bx bx-show me-1"></i>' . e(__('Details')) . '</a>'
                . ($row->isDraft() && $user->can(static::SCREEN . '.create')
                    ? '<a href="' . e(route(static::SCREEN . '.edit', $row->id)) . '" class="btn btn-sm btn-icon btn-outline-secondary" title="' . e(__('Edit')) . '" aria-label="' . e(__('Edit')) . '"><i class="bx bx-edit-alt"></i></a>'
                    : '')
                . '</div>')
            ->rawColumns(['number', 'warehouse', 'status_badge', 'actions'])
            ->make(true);
    }

    //------------------------------------------
    /** The items of a warehouse with what it has of each, for the form. */
    public function items(Request $request): JsonResponse
    {
        $data = $request->validate([
            'entity_id' => ['required', 'integer'],
            'warehouse_id' => ['required', 'integer'],
        ]);

        return response()->json(['items' => $this->stockService->itemsOfWarehouse((int) $data['entity_id'], (int) $data['warehouse_id'])]);
    }

    //------------------------------------------
    public function create(Request $request): View
    {
        $type = in_array($request->query('type'), static::TYPES, true) ? $request->query('type') : static::TYPES[0];

        return $this->form($request, $type);
    }

    //------------------------------------------
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'entity_id' => ['required', 'integer', 'exists:entities,id'],
            'type' => ['required', Rule::in(static::TYPES)],
        ]);
        $entityId = (int) $data['entity_id'];
        $fields = $this->validated($request, $entityId, $data['type']);
        $document = $this->service->saveDraft(null, $entityId, $data['type'], $fields, $fields['lines'], $request->user()->id);

        return $this->to($document)->with('success', __('The draft was saved. Review it, then post it.'));
    }

    //------------------------------------------
    public function show(StockDocument $document): View
    {
        $this->belongsHere($document);
        $document = $this->service->findWithDetails($document->id);
        $plan = $document->isDraft() ? $this->service->preview($document) : null;

        return view('inventory::stock.show', $this->screen() + [
            'document' => $document,
            'plan' => $plan,
            'accounts' => $plan ? $this->settings->accountNames(array_column($plan['entry'], 'account_id')) : [],
            'costCenterNames' => $this->costCenters->getAll(['entity_id' => $document->entity_id])->pluck('name', 'id'),
            'bookValue' => $document->type === StockDocument::TYPE_OPENING ? $this->service->bookValue($document) : null,
        ] + $this->printing->forIndex());
    }

    //------------------------------------------
    public function edit(Request $request, StockDocument $document): View|RedirectResponse
    {
        $this->belongsHere($document);

        return $document->isDraft()
            ? $this->form($request, $document->type, $document->load('lines.item.translations', 'lines.item.unit.translations'))
            : $this->to($document)->withErrors(['status' => __('This document is already posted, so it cannot be changed.')]);
    }

    //------------------------------------------
    public function update(Request $request, StockDocument $document): RedirectResponse
    {
        $this->belongsHere($document);
        $fields = $this->validated($request, $document->entity_id, $document->type);
        $this->service->saveDraft($document, $document->entity_id, $document->type, $fields, $fields['lines'], $request->user()->id);

        return $this->to($document)->with('success', __('The draft was saved. Review it, then post it.'));
    }

    //------------------------------------------
    public function post(Request $request, StockDocument $document): RedirectResponse
    {
        $this->belongsHere($document);

        try {
            $this->service->post($document, $request->user()->id);
        } catch (ValidationException $e) {
            return $this->to($document)->withErrors($e->errors());
        }

        return $this->to($document)->with('success', __('The document was posted: the stock and the books are updated.'));
    }

    //------------------------------------------
    public function destroy(StockDocument $document): RedirectResponse
    {
        $this->belongsHere($document);

        try {
            $this->service->deleteDraft($document);
        } catch (ValidationException $e) {
            return $this->to($document)->withErrors($e->errors());
        }

        return redirect()->route(static::SCREEN . '.index', ['entity_id' => $document->entity_id])->with('success', __('The draft was deleted.'));
    }

    //------------------------------------------
    public function print(Request $request, StockDocument $document): View
    {
        $this->belongsHere($document);

        return view('inventory::stock.print', [
            'document' => $this->service->findWithDetails($document->id),
            ...$this->printing->forPrint($request->integer('template_id') ?: null),
        ]);
    }

    //------------------------------------------
    protected function form(Request $request, string $type, ?StockDocument $document = null): View
    {
        [$entities, $selectedEntity] = $document
            ? [collect([$document->entity]), $document->entity]
            : $this->entities($request);
        $entityId = $selectedEntity?->id;

        return view('inventory::stock.form', $this->screen() + [
            'type' => $type,
            'document' => $document,
            'entities' => $entities,
            'selectedEntity' => $selectedEntity,
            'warehouses' => $entityId ? $this->stockService->warehouses($entityId, [$document?->warehouse_id, $document?->to_warehouse_id]) : collect(),
            'reasons' => $entityId && $type === StockDocument::TYPE_ISSUE ? $this->settings->selectableReasons($entityId, $document?->issue_reason_id) : collect(),
            'costCenters' => $entityId ? $this->costCenters->getAll(['entity_id' => $entityId, 'status' => CostCenterStatus::ACTIVE->value]) : collect(),
            'accounts' => $entityId && $type === StockDocument::TYPE_ISSUE ? $this->settings->accounts($entityId) : collect(),
        ]);
    }

    //------------------------------------------
    protected function validated(Request $request, int $entityId, string $type): array
    {
        // One JSON field: hundreds of lines would pass PHP's limit on the number of fields, and be cut in silence
        if (is_string($request->input('lines'))) {
            $request->merge(['lines' => json_decode($request->input('lines'), true) ?: []]);
        }

        $ofEntity = fn (string $table) => Rule::exists($table, 'id')->where('entity_id', $entityId);
        $isCount = in_array($type, StockDocument::COUNTS, true);

        return $request->validate([
            'document_date' => ['required', 'date'],
            'warehouse_id' => ['required', 'integer'],
            'to_warehouse_id' => [Rule::requiredIf($type === StockDocument::TYPE_TRANSFER), 'nullable', 'integer'],
            'cost_center_id' => ['nullable', 'integer', $ofEntity('accounting_cost_centers')],
            'issue_reason_id' => ['nullable', 'integer', $ofEntity('inventory_issue_reasons')],
            'recipient' => ['nullable', 'string', 'max:150'],
            'makes_entry' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1', 'max:' . StockDocumentService::MAX_LINES],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.quantity' => $isCount ? ['nullable'] : ['required', 'numeric', 'gt:0', 'max:99999999'],
            'lines.*.counted_quantity' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'lines.*.expense_account_id' => ['nullable', 'integer'],
            'lines.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'document_date.required' => __('Enter the date.'),
            'document_date.date' => __('Enter the date.'),
            'warehouse_id.required' => __('Choose the warehouse.'),
            'to_warehouse_id.required' => __('Choose the receiving warehouse.'),
            'lines.required' => __('Add at least one item.'),
            'lines.max' => __('The document has more than :count lines.', ['count' => StockDocumentService::MAX_LINES]),
            'lines.*.quantity.*' => __('Every line needs a quantity greater than zero.'),
            'lines.*.counted_quantity.*' => __('A counted quantity must be zero or more.'),
            'lines.*.unit_cost.*' => __('A unit cost must be zero or more.'),
        ]);
    }

    //------------------------------------------
    /** @return array{0: \Illuminate\Support\Collection, 1: ?\Modules\Accounting\Models\Entity} */
    protected function entities(Request $request): array
    {
        $entities = $this->entityService->getAllEntities()->sortBy('id')->values();

        return [$entities, $entities->firstWhere('id', $request->integer('entity_id')) ?? $entities->first()];
    }

    //------------------------------------------
    protected function screen(): array
    {
        return ['screen' => static::SCREEN, 'types' => static::TYPES, 'typeLabels' => StockDocument::typeLabels()];
    }

    //------------------------------------------
    /** A count is not opened from the screen of issues, where another permission guards it. */
    protected function belongsHere(StockDocument $document): void
    {
        abort_unless(in_array($document->type, static::TYPES, true), 404);
    }

    //------------------------------------------
    protected function to(StockDocument $document): RedirectResponse
    {
        return redirect()->route(static::SCREEN . '.show', $document->id);
    }
}
