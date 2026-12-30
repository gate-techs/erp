<?php

namespace Modules\Inventory\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Models\Account;
use Modules\Inventory\Models\InventorySetting;
use Modules\Inventory\Models\IssueReason;
use Modules\Inventory\Models\ItemCategory;
use Modules\Inventory\Models\StockDocument;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Repositories\Contracts\InventorySettingRepositoryInterface;

class InventorySettingRepository implements InventorySettingRepositoryInterface
{
    //------------------------------------------
    public function forEntity(int $entityId): InventorySetting
    {
        return InventorySetting::firstOrNew(['entity_id' => $entityId]);
    }

    //------------------------------------------
    public function save(int $entityId, array $data): InventorySetting
    {
        return InventorySetting::updateOrCreate(['entity_id' => $entityId], $data);
    }

    //------------------------------------------
    public function warehouses(int $entityId): Collection
    {
        return Warehouse::with('translations')->where('entity_id', $entityId)->orderBy('id')->get();
    }

    //------------------------------------------
    public function saveWarehouses(int $entityId, array $rows): void
    {
        foreach ($rows as $warehouseId => $fields) {
            Warehouse::where('entity_id', $entityId)->whereKey($warehouseId)->update($fields);
        }
    }

    //------------------------------------------
    public function categories(): Collection
    {
        return ItemCategory::with('translations')->orderBy('id')->get();
    }

    //------------------------------------------
    public function categoryAccounts(int $entityId): array
    {
        return DB::table('inventory_category_accounts')->where('entity_id', $entityId)->get()
            ->mapWithKeys(fn (object $row) => [$row->item_category_id => [
                'expense' => $row->expense_account_id,
                'income' => $row->income_account_id,
                'cost' => $row->cost_account_id,
            ]])->all();
    }

    //------------------------------------------
    public function saveCategoryAccounts(int $entityId, array $accounts): void
    {
        foreach ($accounts as $categoryId => $own) {
            $key = ['entity_id' => $entityId, 'item_category_id' => $categoryId];

            array_filter($own)
                ? DB::table('inventory_category_accounts')->updateOrInsert($key, [
                    'expense_account_id' => $own['expense'] ?? null,
                    'income_account_id' => $own['income'] ?? null,
                    'cost_account_id' => $own['cost'] ?? null,
                    'updated_at' => now(),
                ])
                : DB::table('inventory_category_accounts')->where($key)->delete();
        }
    }

    //------------------------------------------
    public function accounts(int $entityId): Collection
    {
        return Account::with('translations')->where('entity_id', $entityId)->posting()->active()->orderBy('code')->get();
    }

    //------------------------------------------
    public function accountNames(array $ids): array
    {
        return Account::with('translations')->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Account $account) => [$account->id => "[{$account->code}] {$account->name}"])
            ->all();
    }

    //------------------------------------------
    public function reasons(int $entityId): Collection
    {
        return IssueReason::with('account.translations')->where('entity_id', $entityId)->orderBy('id')->get();
    }

    //------------------------------------------
    public function selectableReasons(int $entityId, ?int $alwaysIncludeId = null): Collection
    {
        return IssueReason::where('entity_id', $entityId)
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $alwaysIncludeId))
            ->orderBy('id')
            ->get();
    }

    //------------------------------------------
    public function saveReason(?IssueReason $reason, array $data): IssueReason
    {
        $reason ??= new IssueReason();
        $reason->fill($data)->save();

        return $reason;
    }

    //------------------------------------------
    public function reasonIsUsed(IssueReason $reason): bool
    {
        return StockDocument::where('issue_reason_id', $reason->id)->exists();
    }

    //------------------------------------------
    public function deleteReason(IssueReason $reason): void
    {
        $reason->delete();
    }
}
