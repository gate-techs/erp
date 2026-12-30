<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Enums\FixedAssetStatus;
use Modules\Accounting\Enums\RecognitionExecutionMode;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\FixedAsset;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Services\FixedAssetService;
use Yajra\DataTables\Facades\DataTables;

class FixedAssetController extends Controller
{
    public function __construct(
        protected FixedAssetService $service
    ) {}

    public function index(Request $request): View
    {
        $entities = Entity::with('translations')->orderBy('id')->get();
        $selectedEntityId = $request->filled('entity_id') ? (int) $request->get('entity_id') : $entities->first()?->id;
        $selectedEntity = $selectedEntityId ? $entities->firstWhere('id', $selectedEntityId) : $entities->first();

        $statuses = FixedAssetStatus::cases();
        $costCenters = $selectedEntity
            ? CostCenter::with('translations')->where('entity_id', $selectedEntity->id)->active()->orderBy('code')->get()
            : collect();

        return view('accounting::fixed-assets.index', compact(
            'entities',
            'selectedEntity',
            'statuses',
            'costCenters'
        ));
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->service->getDataTableQuery($request->only(['entity_id', 'status', 'cost_center_id']))
            ->with([
                'entity.translations',
                'assetAccount.translations',
                'costCenter.translations',
            ]);

        $locale = app()->getLocale();

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->filterColumn('asset_info', function ($q, $keyword) {
                $q->where(function ($sub) use ($keyword) {
                    $sub->where('accounting_fixed_assets.asset_code', 'like', "%{$keyword}%")
                        ->orWhere('accounting_fixed_assets.name', 'like', "%{$keyword}%")
                        ->orWhere('accounting_fixed_assets.serial_number', 'like', "%{$keyword}%");
                });
            })
            ->orderColumn('asset_info', fn ($q, $order) => $q->orderBy('accounting_fixed_assets.asset_code', $order))
            ->addColumn('asset_info', function (FixedAsset $asset) {
                $showUrl = route('accounting.fixed-assets.show', $asset->id);
                $sn = $asset->serial_number
                    ? '<small class="text-muted d-block">' . e(__('S/N')) . ': ' . e($asset->serial_number) . '</small>'
                    : '';

                return '<div class="d-flex flex-column">
                    <a href="' . e($showUrl) . '" class="fw-bold text-heading">' . e($asset->name) . '</a>
                    <small class="text-primary font-monospace fw-semibold">' . e($asset->asset_code) . '</small>' . $sn . '
                </div>';
            })
            ->addColumn('asset_account', function (FixedAsset $asset) use ($locale) {
                if (!$asset->assetAccount) {
                    return '<span class="text-muted">—</span>';
                }
                $name = $asset->assetAccount->translate($locale)?->name
                    ?? $asset->assetAccount->translate('ar')?->name
                    ?? $asset->assetAccount->code;

                return '<span class="font-monospace fw-semibold">' . e($asset->assetAccount->code) . '</span>
                    <small class="text-muted d-block">' . e($name) . '</small>';
            })
            ->editColumn('purchase_date', fn (FixedAsset $asset) => $asset->purchase_date?->format('Y-m-d') ?? '—')
            ->editColumn('purchase_cost', fn (FixedAsset $asset) => '<span class="fw-semibold">' . number_format((float) $asset->purchase_cost, 3) . '</span>')
            ->editColumn('accumulated_depreciation', fn (FixedAsset $asset) => '<span class="text-warning">' . number_format((float) $asset->accumulated_depreciation, 3) . '</span>')
            ->addColumn('net_book_value', fn (FixedAsset $asset) => '<span class="fw-bold text-success">' . number_format($asset->net_book_value, 3) . '</span>')
            ->addColumn('status_badge', fn (FixedAsset $asset) => '<span class="badge ' . e($asset->status->badgeClass()) . '">' . e($asset->status->label()) . '</span>')
            ->addColumn('actions', function (FixedAsset $asset) {
                $showUrl = route('accounting.fixed-assets.show', $asset->id);
                $editBtn = '';
                if (auth()->user()?->can('accounting.fixed-assets.edit')) {
                    $editUrl = route('accounting.fixed-assets.edit', $asset->id);
                    $editBtn = '<a href="' . e($editUrl) . '" class="btn btn-sm btn-outline-secondary" title="' . e(__('Edit')) . '">
                        <i class="icon-base bx bx-edit-alt"></i>
                    </a>';
                }
                return '<div class="d-inline-flex gap-1">' . $editBtn . '<a href="' . e($showUrl) . '" class="btn btn-sm btn-outline-primary">
                    <i class="icon-base bx bx-show me-1"></i>' . e(__('Details')) . '
                </a></div>';
            })
            ->rawColumns(['asset_info', 'asset_account', 'purchase_cost', 'accumulated_depreciation', 'net_book_value', 'status_badge', 'actions'])
            ->make(true);
    }

    public function create(Request $request): View
    {
        $entities = Entity::with('translations')->orderBy('id')->get();
        $selectedEntityId = (int) ($request->get('entity_id') ?: $entities->first()?->id);
        $selectedEntity = $entities->firstWhere('id', $selectedEntityId) ?? $entities->first();

        $assetAccounts = collect();
        $expenseAccounts = collect();
        $paymentAccounts = collect();
        $journals = collect();
        $costCenters = collect();
        $accountCodeMap = [];

        if ($selectedEntity) {
            $allPostingAccounts = Account::with('translations')
                ->where('entity_id', $selectedEntity->id)
                ->posting()
                ->active()
                ->orderBy('code')
                ->get();

            $assetAccounts = $allPostingAccounts->filter(fn ($a) => $a->account_type === AccountType::ASSET)->values();
            $expenseAccounts = $allPostingAccounts->filter(fn ($a) => $a->account_type === AccountType::EXPENSE)->values();
            $paymentAccounts = $allPostingAccounts->filter(fn ($a) => in_array($a->account_type, [AccountType::ASSET, AccountType::LIABILITY], true))->values();

            foreach ($allPostingAccounts as $acc) {
                $accountCodeMap[$acc->code] = $acc->id;
            }

            $journals = Journal::with('translations')
                ->where('entity_id', $selectedEntity->id)
                ->where('is_active', true)
                ->orderBy('code')
                ->get();

            $costCenters = CostCenter::with('translations')
                ->where('entity_id', $selectedEntity->id)
                ->active()
                ->orderBy('code')
                ->get();
        }

        $suggestedCode = $selectedEntity ? $this->service->generateNextCode($selectedEntity->id) : 'FA-0001';

        return view('accounting::fixed-assets.create', compact(
            'entities',
            'selectedEntity',
            'assetAccounts',
            'expenseAccounts',
            'paymentAccounts',
            'journals',
            'costCenters',
            'accountCodeMap',
            'suggestedCode'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $entityId = (int) $request->input('entity_id');

        $validated = $request->validate([
            'entity_id' => ['required', 'integer', 'exists:entities,id'],
            'asset_code' => [
                'nullable',
                'string',
                'max:60',
                Rule::unique('accounting_fixed_assets', 'asset_code')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'name' => ['required', 'string', 'max:191'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'cost_center_id' => [
                'nullable',
                'integer',
                Rule::exists('accounting_cost_centers', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'asset_account_id' => [
                'required',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'accumulated_depreciation_account_id' => [
                'required',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'depreciation_expense_account_id' => [
                'required',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'journal_id' => [
                'nullable',
                'integer',
                Rule::exists('journals', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'acquisition_type' => ['required', Rule::in(['purchase', 'opening'])],
            'payment_account_id' => [
                'nullable',
                'required_if:acquisition_type,purchase',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'purchase_date' => ['required', 'date'],
            'depreciation_start_date' => ['required', 'date'],
            'purchase_cost' => ['required', 'numeric', 'min:0.001'],
            'salvage_value' => ['nullable', 'numeric', 'min:0'],
            'opening_accumulated_depreciation' => ['nullable', 'numeric', 'min:0'],
            'useful_life_months' => ['required', 'integer', 'min:1', 'max:600'],
            'execution_mode' => ['required', Rule::in(RecognitionExecutionMode::values())],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $asset = $this->service->createAsset($validated, auth()->id());

            return redirect()
                ->route('accounting.fixed-assets.show', $asset->id)
                ->with('success', __('Fixed asset created and monthly depreciation schedule generated successfully.'));
        } catch (ValidationException $e) {
            return redirect()
                ->route('accounting.fixed-assets.create', ['entity_id' => $entityId])
                ->withErrors($e->errors())
                ->withInput();
        }
    }

    public function show(FixedAsset $fixedAsset): View
    {
        $fixedAsset = $this->service->findWithDetails($fixedAsset->id);

        $proceedsAccounts = Account::with('translations')
            ->where('entity_id', $fixedAsset->entity_id)
            ->where('account_type', AccountType::ASSET->value)
            ->posting()
            ->active()
            ->orderBy('code')
            ->get();

        $gainLossAccounts = Account::with('translations')
            ->where('entity_id', $fixedAsset->entity_id)
            ->whereIn('account_type', [AccountType::INCOME->value, AccountType::EXPENSE->value])
            ->posting()
            ->active()
            ->orderBy('code')
            ->get();

        return view('accounting::fixed-assets.show', compact(
            'fixedAsset',
            'proceedsAccounts',
            'gainLossAccounts'
        ));
    }

    public function edit(FixedAsset $fixedAsset): View
    {
        $fixedAsset->load(['entity.translations']);
        $entityId = (int) $fixedAsset->entity_id;

        $allPostingAccounts = Account::with('translations')
            ->where('entity_id', $entityId)
            ->posting()
            ->active()
            ->orderBy('code')
            ->get();

        $assetAccounts = $allPostingAccounts->filter(fn ($a) => $a->account_type === AccountType::ASSET)->values();
        $expenseAccounts = $allPostingAccounts->filter(fn ($a) => $a->account_type === AccountType::EXPENSE)->values();

        $journals = Journal::with('translations')
            ->where('entity_id', $entityId)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        $costCenters = CostCenter::with('translations')
            ->where('entity_id', $entityId)
            ->active()
            ->orderBy('code')
            ->get();

        $hasPostedDep = $fixedAsset->depreciations()
            ->whereIn('status', ['posted', 'draft'])
            ->exists();

        return view('accounting::fixed-assets.edit', compact(
            'fixedAsset',
            'assetAccounts',
            'expenseAccounts',
            'journals',
            'costCenters',
            'hasPostedDep'
        ));
    }

    public function update(Request $request, FixedAsset $fixedAsset): RedirectResponse
    {
        $entityId = (int) $fixedAsset->entity_id;
        $hasPostedDep = $fixedAsset->depreciations()
            ->whereIn('status', ['posted', 'draft'])
            ->exists();

        $rules = [
            'asset_code' => [
                'required',
                'string',
                'max:60',
                Rule::unique('accounting_fixed_assets', 'asset_code')
                    ->where(fn ($q) => $q->where('entity_id', $entityId))
                    ->ignore($fixedAsset->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'cost_center_id' => [
                'nullable',
                'integer',
                Rule::exists('accounting_cost_centers', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'journal_id' => [
                'nullable',
                'integer',
                Rule::exists('journals', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'execution_mode' => ['required', Rule::in(['draft', 'auto_post'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];

        if (!$hasPostedDep && $fixedAsset->status->value !== 'disposed') {
            $rules = array_merge($rules, [
                'asset_account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId))],
                'accumulated_depreciation_account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId))],
                'depreciation_expense_account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId))],
                'purchase_date' => ['required', 'date'],
                'depreciation_start_date' => ['required', 'date'],
                'purchase_cost' => ['required', 'numeric', 'min:0'],
                'salvage_value' => ['nullable', 'numeric', 'min:0'],
                'opening_accumulated_depreciation' => ['nullable', 'numeric', 'min:0'],
                'useful_life_months' => ['required', 'integer', 'min:1', 'max:600'],
            ]);
        }

        $validated = $request->validate($rules);

        $this->service->updateAsset($fixedAsset, $validated, auth()->id());

        return redirect()
            ->route('accounting.fixed-assets.show', $fixedAsset->id)
            ->with('success', __('Fixed asset updated successfully.'));
    }

    public function activate(FixedAsset $fixedAsset): RedirectResponse
    {
        try {
            $this->service->activateAsset($fixedAsset, auth()->id());

            return redirect()
                ->route('accounting.fixed-assets.show', $fixedAsset->id)
                ->with('success', __('The asset is active and its depreciation schedule is ready.'));
        } catch (ValidationException $e) {
            return redirect()
                ->route('accounting.fixed-assets.show', $fixedAsset->id)
                ->withErrors($e->errors());
        }
    }

    public function togglePause(FixedAsset $fixedAsset): RedirectResponse
    {
        try {
            $this->service->togglePause($fixedAsset, auth()->id());

            return redirect()
                ->route('accounting.fixed-assets.show', $fixedAsset->id)
                ->with('success', __('Asset status updated successfully.'));
        } catch (ValidationException $e) {
            return redirect()
                ->route('accounting.fixed-assets.show', $fixedAsset->id)
                ->withErrors($e->errors());
        }
    }

    public function dispose(Request $request, FixedAsset $fixedAsset): RedirectResponse
    {
        $entityId = $fixedAsset->entity_id;

        $validated = $request->validate([
            'disposal_date' => ['required', 'date'],
            'disposal_amount' => ['nullable', 'numeric', 'min:0'],
            'proceeds_account_id' => [
                'nullable',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'gain_loss_account_id' => [
                'nullable',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'disposal_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->service->disposeAsset($fixedAsset, $validated, auth()->id());

            return redirect()
                ->route('accounting.fixed-assets.show', $fixedAsset->id)
                ->with('success', __('Fixed asset disposed and journal entry generated successfully.'));
        } catch (ValidationException $e) {
            return redirect()
                ->route('accounting.fixed-assets.show', $fixedAsset->id)
                ->withErrors($e->errors());
        }
    }

    public function destroy(FixedAsset $fixedAsset): RedirectResponse
    {
        $entityId = $fixedAsset->entity_id;

        try {
            $this->service->deleteAsset($fixedAsset);

            return redirect()
                ->route('accounting.fixed-assets.index', ['entity_id' => $entityId])
                ->with('success', __('Fixed asset deleted successfully.'));
        } catch (ValidationException $e) {
            return redirect()
                ->route('accounting.fixed-assets.index', ['entity_id' => $entityId])
                ->withErrors($e->errors());
        }
    }
}
