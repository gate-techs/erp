<?php

namespace Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Accounting\Models\Entity;
use Modules\Inventory\Models\Supplier;
use Modules\Inventory\Services\SupplierService;
use Yajra\DataTables\Facades\DataTables;

class SupplierController extends Controller
{
    public function __construct(
        protected SupplierService $service
    ) {}

    public function index(Request $request): View
    {
        $entities = Entity::with('translations')->orderBy('id')->get();
        $selectedEntityId = $request->filled('entity_id') ? (int) $request->get('entity_id') : $entities->first()?->id;
        $selectedEntity = $selectedEntityId ? $entities->firstWhere('id', $selectedEntityId) : $entities->first();

        return view('inventory::suppliers.index', compact('entities', 'selectedEntity'));
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->service->getDataTableQuery($request->only(['entity_id', 'is_active']))
            ->with(['entity.translations']);

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->filterColumn('supplier_info', function ($q, $keyword) {
                $q->where(function ($sub) use ($keyword) {
                    $sub->where('inventory_suppliers.code', 'like', "%{$keyword}%")
                        ->orWhere('inventory_suppliers.name', 'like', "%{$keyword}%")
                        ->orWhere('inventory_suppliers.phone', 'like', "%{$keyword}%")
                        ->orWhere('inventory_suppliers.tax_number', 'like', "%{$keyword}%");
                });
            })
            ->orderColumn('supplier_info', fn ($q, $order) => $q->orderBy('inventory_suppliers.code', $order))
            ->addColumn('supplier_info', function (Supplier $s) {
                return '<div class="d-flex flex-column">
                    <span class="fw-bold text-heading">' . e($s->name) . '</span>
                    <small class="text-primary font-monospace fw-semibold">' . e($s->code) . '</small>
                </div>';
            })
            ->addColumn('contact', function (Supplier $s) {
                $parts = [];
                if ($s->phone) $parts[] = '<span>' . e($s->phone) . '</span>';
                if ($s->email) $parts[] = '<small class="text-muted d-block">' . e($s->email) . '</small>';
                return !empty($parts) ? implode('', $parts) : '<span class="text-muted">—</span>';
            })
            ->addColumn('balance_due', function (Supplier $s) {
                $billed = (float) ($s->total_billed ?? 0);
                $paid = (float) ($s->total_paid ?? 0);
                $due = round(max(0, $billed - $paid), 4);
                $cls = $due > 0 ? 'text-danger fw-bold' : 'text-success fw-semibold';
                return '<span class="' . $cls . '">' . number_format($due, 3) . '</span>';
            })
            ->addColumn('status_badge', function (Supplier $s) {
                return $s->is_active
                    ? '<span class="badge bg-label-success">' . e(__('Active')) . '</span>'
                    : '<span class="badge bg-label-secondary">' . e(__('Inactive')) . '</span>';
            })
            ->addColumn('actions', function (Supplier $s) {
                $editUrl = route('inventory.suppliers.edit', $s->id);
                $deleteUrl = route('inventory.suppliers.destroy', $s->id);
                $csrf = csrf_field();
                $method = method_field('DELETE');
                $confirm = e(__('Are you sure you want to delete this supplier?'));

                $html = '<div class="d-inline-flex gap-1">';
                if (auth()->user()?->can('inventory.suppliers.edit')) {
                    $html .= '<a href="' . e($editUrl) . '" class="btn btn-sm btn-icon btn-label-primary" title="' . e(__('Edit')) . '"><i class="icon-base bx bx-edit"></i></a>';
                }
                if (auth()->user()?->can('inventory.suppliers.delete')) {
                    $html .= '<form method="POST" action="' . e($deleteUrl) . '" class="m-0" onsubmit="return confirm(\'' . $confirm . '\');">' . $csrf . $method . '<button type="submit" class="btn btn-sm btn-icon btn-label-danger" title="' . e(__('Delete')) . '"><i class="icon-base bx bx-trash"></i></button></form>';
                }
                $html .= '</div>';

                return $html;
            })
            ->rawColumns(['supplier_info', 'contact', 'balance_due', 'status_badge', 'actions'])
            ->make(true);
    }

    public function create(Request $request): View
    {
        $entities = Entity::with('translations')->orderBy('id')->get();
        $selectedEntityId = (int) ($request->get('entity_id') ?: $entities->first()?->id);
        $selectedEntity = $entities->firstWhere('id', $selectedEntityId) ?? $entities->first();
        $suggestedCode = $selectedEntity ? $this->service->generateNextCode($selectedEntity->id) : 'SUP-0001';

        return view('inventory::suppliers.create', compact('entities', 'selectedEntity', 'suggestedCode'));
    }

    public function store(Request $request): RedirectResponse
    {
        $entityId = (int) $request->input('entity_id');

        $validated = $request->validate([
            'entity_id' => ['required', 'integer', 'exists:entities,id'],
            'code' => [
                'nullable',
                'string',
                'max:60',
                Rule::unique('inventory_suppliers', 'code')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'name' => ['required', 'string', 'max:191'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'tax_number' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $validated['is_active'] = $request->boolean('is_active', true);

        $this->service->create($validated, auth()->id());

        return redirect()
            ->route('inventory.suppliers.index', ['entity_id' => $entityId])
            ->with('success', __('Supplier created successfully.'));
    }

    public function edit(Supplier $supplier): View
    {
        $entities = Entity::with('translations')->orderBy('id')->get();

        return view('inventory::suppliers.edit', compact('supplier', 'entities'));
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:60',
                Rule::unique('inventory_suppliers', 'code')
                    ->where(fn ($q) => $q->where('entity_id', $supplier->entity_id))
                    ->ignore($supplier->id),
            ],
            'name' => ['required', 'string', 'max:191'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'tax_number' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $validated['is_active'] = $request->boolean('is_active', true);

        $this->service->update($supplier, $validated, auth()->id());

        return redirect()
            ->route('inventory.suppliers.index', ['entity_id' => $supplier->entity_id])
            ->with('success', __('Supplier updated successfully.'));
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        $entityId = $supplier->entity_id;

        try {
            $this->service->delete($supplier);

            return redirect()
                ->route('inventory.suppliers.index', ['entity_id' => $entityId])
                ->with('success', __('Supplier deleted successfully.'));
        } catch (ValidationException $e) {
            return redirect()
                ->route('inventory.suppliers.index', ['entity_id' => $entityId])
                ->withErrors($e->errors());
        }
    }
}
