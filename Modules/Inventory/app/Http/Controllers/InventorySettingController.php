<?php

namespace Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Services\CostCenterService;
use Modules\Accounting\Services\EntityService;
use Modules\Inventory\Models\IssueReason;
use Modules\Inventory\Services\InventorySettingService;
use Modules\Inventory\Support\CostLayers;

/** Cost method, accounts of the warehouses and of the item categories, and issue reasons. */
class InventorySettingController extends Controller
{
    public function __construct(
        protected InventorySettingService $service,
        protected EntityService $entities,
        protected CostCenterService $costCenters
    ) {}

    //------------------------------------------
    public function edit(Request $request): View
    {
        $entities = $this->entities->getAllEntities()->sortBy('id')->values();
        $selectedEntity = $entities->firstWhere('id', $request->integer('entity_id')) ?? $entities->first();

        return view('inventory::stock.settings', compact('entities', 'selectedEntity')
            + ($selectedEntity ? $this->service->screen($selectedEntity->id) + ['costCenters' => $this->costCenters->getAll(['entity_id' => $selectedEntity->id])] : []));
    }

    //------------------------------------------
    public function update(Request $request): RedirectResponse
    {
        $entityId = (int) $request->validate(['entity_id' => ['required', 'integer', 'exists:entities,id']])['entity_id'];
        $data = $request->validate([
            'cost_method' => ['required', Rule::in(CostLayers::METHODS)],
            'warehouses' => ['nullable', 'array'],
            // What a warehouse holds is an asset
            'warehouses.*' => ['nullable', 'integer', $this->account($entityId)->where('account_type', AccountType::ASSET->value)],
            'warehouse_centers' => ['nullable', 'array'],
            'warehouse_centers.*' => ['nullable', 'integer', Rule::exists('accounting_cost_centers', 'id')->where('entity_id', $entityId)],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['nullable', 'integer', $this->account($entityId)],
            'incomes' => ['nullable', 'array'],
            'incomes.*' => ['nullable', 'integer', $this->account($entityId)],
            'costs' => ['nullable', 'array'],
            'costs.*' => ['nullable', 'integer', $this->account($entityId)],
        ], ['*' => __('Choose a posting account of this entity.')]);
        $this->service->save($entityId, $data, $request->user()->id);

        return $this->back($entityId, __('The inventory settings were saved.'));
    }

    //------------------------------------------
    public function storeReason(Request $request): RedirectResponse
    {
        $entityId = (int) $request->validate(['entity_id' => ['required', 'integer', 'exists:entities,id']])['entity_id'];
        $this->service->saveReason(null, $this->reason($request, $entityId) + ['entity_id' => $entityId]);

        return $this->back($entityId, __('The issue reason was saved.'));
    }

    //------------------------------------------
    public function updateReason(Request $request, IssueReason $reason): RedirectResponse
    {
        $this->service->saveReason($reason, $this->reason($request, $reason->entity_id));

        return $this->back($reason->entity_id, __('The issue reason was saved.'));
    }

    //------------------------------------------
    public function destroyReason(IssueReason $reason): RedirectResponse
    {
        try {
            $this->service->deleteReason($reason);
        } catch (ValidationException $e) {
            return $this->back($reason->entity_id)->withErrors($e->errors());
        }

        return $this->back($reason->entity_id, __('The issue reason was deleted.'));
    }

    //------------------------------------------
    private function reason(Request $request, int $entityId): array
    {
        return $request->validate([
            'name_ar' => ['required', 'string', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'account_id' => ['nullable', 'integer', $this->account($entityId)],
        ], [
            'name_ar.required' => __('Enter the name in Arabic.'),
            'account_id.*' => __('Choose a posting account of this entity.'),
        ]) + ['is_active' => $request->boolean('is_active')];
    }

    //------------------------------------------
    private function account(int $entityId): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists('accounts', 'id')->where('entity_id', $entityId)->where('allow_posting', true)->where('is_active', true);
    }

    //------------------------------------------
    private function back(int $entityId, ?string $message = null): RedirectResponse
    {
        $redirect = redirect()->route('inventory.stock-settings.edit', ['entity_id' => $entityId]);

        return $message ? $redirect->with('success', $message) : $redirect;
    }
}
