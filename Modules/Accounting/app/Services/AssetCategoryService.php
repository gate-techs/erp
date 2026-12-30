<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Models\AssetCategory;
use Modules\Accounting\Repositories\Contracts\AssetCategoryRepositoryInterface;

class AssetCategoryService
{
    private const ACCOUNT_FIELDS = ['asset_account_id', 'accumulated_depreciation_account_id', 'depreciation_expense_account_id'];

    public function __construct(
        protected AssetCategoryRepositoryInterface $repository
    ) {}

    //--------------------------------------------------
    public function all(): Collection
    {
        return $this->repository->all();
    }

    //--------------------------------------------------
    public function find(int $id): AssetCategory
    {
        return $this->repository->find($id) ?? abort(404);
    }

    //--------------------------------------------------
    public function formEntities(): Collection
    {
        return $this->repository->formEntities();
    }

    //--------------------------------------------------
    public function accountsOf(int $entityId): Collection
    {
        return $this->repository->accountsOf($entityId);
    }

    //--------------------------------------------------
    /** An entity gets the three accounts or none of them, and only its own. */
    public function save(?AssetCategory $category, array $data): AssetCategory
    {
        $accounts = [];
        $errors = [];

        foreach ($this->repository->formEntities() as $row) {
            $entityId = $row->entity->id;
            $chosen = array_filter(array_map('intval', array_intersect_key($data['accounts'][$entityId] ?? [], array_flip([...self::ACCOUNT_FIELDS, 'journal_id']))));
            $chosenAccounts = array_intersect_key($chosen, array_flip(self::ACCOUNT_FIELDS));

            if (!$chosenAccounts) {
                $accounts[$entityId] = [];
                continue;
            }

            $isOwn = $row->accounts->whereIn('id', $chosenAccounts)->count() === count(array_unique($chosenAccounts))
                && (!isset($chosen['journal_id']) || $row->journals->contains('id', $chosen['journal_id']));

            if (count(array_unique($chosenAccounts)) !== count(self::ACCOUNT_FIELDS) || !$isOwn) {
                $errors["accounts.{$entityId}"] = [__('Choose three different accounts of :entity, or leave them all empty.', ['entity' => $row->entity->name])];
            }

            $accounts[$entityId] = $chosen + ['journal_id' => null];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $this->repository->save($category, array_intersect_key($data, array_flip(['name_ar', 'name_en', 'useful_life_months'])), $accounts);
    }

    //--------------------------------------------------
    public function delete(AssetCategory $category): void
    {
        if ($this->repository->isUsed($category)) {
            throw ValidationException::withMessages([
                'delete' => [__('This asset category is used by items or assets, so it cannot be deleted.')],
            ]);
        }

        $this->repository->delete($category);
    }

    //--------------------------------------------------
    /**
     * Makes a category of every asset account in the register, with the accounts and the useful life
     * its assets already use, and gives it to those assets and to the items of the same account.
     */
    public function fillFromRegister(): void
    {
        foreach ($this->repository->registeredGroups() as $group) {
            $category = $this->repository->findByAssetAccountCode($group->code);

            if ($category && $this->repository->accountsOf($group->entity_id)->has($category->id)) {
                continue;
            }

            $nameAr = $group->names['ar'] ?? $group->names['en'] ?? $group->code;
            $this->repository->save($category, $category ? [] : [
                'name_ar' => $this->withoutCost($nameAr, true),
                'name_en' => $this->withoutCost($group->names['en'] ?? $nameAr, false),
                'useful_life_months' => $group->useful_life_months,
            ], [
                $group->entity_id => [
                    'asset_account_id' => $group->asset_account_id,
                    'accumulated_depreciation_account_id' => $group->accumulated_depreciation_account_id,
                    'depreciation_expense_account_id' => $group->depreciation_expense_account_id,
                    'journal_id' => $group->journal_id,
                ],
            ]);
        }

        $this->repository->copyAccountsByCode();
        $this->repository->linkAssetsAndItems();
    }

    //--------------------------------------------------
    /** "Furniture - Cost" is the account; the category is "Furniture". An account may have both languages: "Furniture - Cost - الأثاث". */
    private function withoutCost(string $accountName, bool $inArabic): string
    {
        if (preg_match('/^(.+?)\s*-\s*cost\s*-\s*(.+)$/iu', trim($accountName), $names)) {
            $accountName = $names[$inArabic ? 2 : 1];
        }

        return preg_replace('/\s*[-–—]\s*(التكلفة|تكلفة|cost)\s*$/iu', '', trim($accountName));
    }
}
