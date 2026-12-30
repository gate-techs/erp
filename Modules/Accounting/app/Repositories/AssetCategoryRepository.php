<?php

namespace Modules\Accounting\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\AssetCategory;
use Modules\Accounting\Models\AssetCategoryAccount;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Repositories\Contracts\AssetCategoryRepositoryInterface;

class AssetCategoryRepository implements AssetCategoryRepositoryInterface
{
    //--------------------------------------------------
    public function all(): Collection
    {
        return AssetCategory::with(['accounts.entity.translations', 'accounts.assetAccount'])->orderBy('id')->get();
    }

    //--------------------------------------------------
    public function find(int $id): ?AssetCategory
    {
        return AssetCategory::with('accounts')->find($id);
    }

    //--------------------------------------------------
    public function save(?AssetCategory $category, array $data, array $accounts): AssetCategory
    {
        return DB::transaction(function () use ($category, $data, $accounts) {
            $category ??= new AssetCategory();
            $category->fill($data)->save();

            foreach ($accounts as $entityId => $entityAccounts) {
                if (!$entityAccounts) {
                    AssetCategoryAccount::where('asset_category_id', $category->id)->where('entity_id', $entityId)->delete();
                    continue;
                }
                AssetCategoryAccount::updateOrCreate(['asset_category_id' => $category->id, 'entity_id' => $entityId], $entityAccounts);
            }

            return $category;
        });
    }

    //--------------------------------------------------
    public function isUsed(AssetCategory $category): bool
    {
        // Deleted rows count too: they still point at the category
        return DB::table('accounting_fixed_assets')->where('asset_category_id', $category->id)->exists()
            || DB::table('items')->where('asset_category_id', $category->id)->exists();
    }

    //--------------------------------------------------
    public function delete(AssetCategory $category): void
    {
        $category->delete();
    }

    //--------------------------------------------------
    public function accountsOf(int $entityId): Collection
    {
        return AssetCategoryAccount::with('category')->where('entity_id', $entityId)->get()->keyBy('asset_category_id');
    }

    //--------------------------------------------------
    public function formEntities(): Collection
    {
        $entities = Entity::with('translations')->orderBy('id')->get();
        $accounts = Account::with('translations')->posting()->active()->orderBy('code')->get()->groupBy('entity_id');
        $journals = Journal::with('translations')->where('is_active', true)->orderBy('code')->get()->groupBy('entity_id');

        return $entities->toBase()->map(fn (Entity $entity) => (object) [
            'entity' => $entity,
            'accounts' => $accounts->get($entity->id, collect()),
            'journals' => $journals->get($entity->id, collect()),
        ]);
    }

    //--------------------------------------------------
    public function registeredGroups(): Collection
    {
        $groups = DB::table('accounting_fixed_assets as asset')
            ->join('accounts as account', 'account.id', '=', 'asset.asset_account_id')
            ->whereNull('asset.deleted_at')
            ->groupBy('asset.entity_id', 'asset.asset_account_id', 'account.code', 'asset.accumulated_depreciation_account_id',
                'asset.depreciation_expense_account_id', 'asset.journal_id', 'asset.useful_life_months')
            ->orderBy('asset.entity_id')
            ->orderBy('account.code')
            ->orderByRaw('COUNT(*) DESC')
            ->get(['asset.entity_id', 'asset.asset_account_id', 'account.code', 'asset.accumulated_depreciation_account_id',
                'asset.depreciation_expense_account_id', 'asset.journal_id', 'asset.useful_life_months'])
            ->unique(fn ($group) => $group->entity_id . '|' . $group->asset_account_id);

        $names = DB::table('account_translations')
            ->whereIn('account_id', $groups->pluck('asset_account_id'))
            ->get(['account_id', 'locale', 'name'])
            ->groupBy('account_id');

        return $groups->each(function ($group) use ($names) {
            $group->names = $names->get($group->asset_account_id, collect())->pluck('name', 'locale')->all();
        })->values();
    }

    //--------------------------------------------------
    public function findByAssetAccountCode(string $code): ?AssetCategory
    {
        return AssetCategory::whereIn('id', DB::table('accounting_asset_category_accounts as category')
            ->join('accounts as account', 'account.id', '=', 'category.asset_account_id')
            ->where('account.code', $code)
            ->select('category.asset_category_id'))->first();
    }

    //--------------------------------------------------
    public function copyAccountsByCode(): void
    {
        $fields = ['asset_account_id', 'accumulated_depreciation_account_id', 'depreciation_expense_account_id'];
        $rows = DB::table('accounting_asset_category_accounts')->orderBy('id')->get();
        $codes = DB::table('accounts')->whereIn('id', $rows->flatMap(fn ($row) => array_map(fn ($field) => $row->{$field}, $fields)))->pluck('code', 'id');
        $journalCodes = DB::table('journals')->whereIn('id', $rows->pluck('journal_id')->filter())->pluck('code', 'id');

        foreach (Entity::pluck('id') as $entityId) {
            $accountIds = Account::where('entity_id', $entityId)->posting()->active()->whereIn('code', $codes)->pluck('id', 'code');
            $journalIds = Journal::where('entity_id', $entityId)->where('is_active', true)->whereIn('code', $journalCodes)->pluck('id', 'code');
            $ready = $rows->where('entity_id', $entityId)->pluck('asset_category_id');

            foreach ($rows->whereNotIn('asset_category_id', $ready)->unique('asset_category_id') as $row) {
                $accounts = array_filter(array_combine($fields, array_map(fn ($field) => $accountIds->get($codes[$row->{$field}]), $fields)));

                if (count($accounts) === count($fields)) {
                    AssetCategoryAccount::create($accounts + [
                        'asset_category_id' => $row->asset_category_id,
                        'entity_id' => $entityId,
                        'journal_id' => $row->journal_id ? $journalIds->get($journalCodes[$row->journal_id]) : null,
                    ]);
                }
            }
        }
    }

    //--------------------------------------------------
    public function linkAssetsAndItems(): void
    {
        DB::table('accounting_asset_category_accounts')->get(['asset_category_id', 'asset_account_id'])->each(function ($row) {
            DB::table('accounting_fixed_assets')
                ->where('asset_account_id', $row->asset_account_id)
                ->whereNull('asset_category_id')
                ->update(['asset_category_id' => $row->asset_category_id]);

            DB::table('items')
                ->where('account_id', $row->asset_account_id)
                ->whereNull('asset_category_id')
                ->update(['asset_category_id' => $row->asset_category_id, 'is_fixed_asset' => true, 'auto_create_asset' => true]);
        });
    }
}
