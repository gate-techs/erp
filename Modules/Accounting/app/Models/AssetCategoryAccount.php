<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The accounts of one asset category in one entity. */
class AssetCategoryAccount extends Model
{
    protected $table = 'accounting_asset_category_accounts';

    protected $fillable = [
        'asset_category_id',
        'entity_id',
        'asset_account_id',
        'accumulated_depreciation_account_id',
        'depreciation_expense_account_id',
        'journal_id',
    ];

    protected $casts = [
        'asset_category_id' => 'integer',
        'entity_id' => 'integer',
        'asset_account_id' => 'integer',
        'accumulated_depreciation_account_id' => 'integer',
        'depreciation_expense_account_id' => 'integer',
        'journal_id' => 'integer',
    ];

    //--------------------------------------------------
    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    //--------------------------------------------------
    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'entity_id');
    }

    //--------------------------------------------------
    public function assetAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'asset_account_id');
    }
}
