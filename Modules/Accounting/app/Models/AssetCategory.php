<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Accounting\Traits\AccountingAuditable;

/** Shared by the entities; the accounts of each entity are in AssetCategoryAccount. */
class AssetCategory extends Model
{
    use AccountingAuditable;

    protected $table = 'accounting_asset_categories';

    protected $fillable = ['name_ar', 'name_en', 'useful_life_months'];

    protected $casts = ['useful_life_months' => 'integer'];

    //--------------------------------------------------
    public function accounts(): HasMany
    {
        return $this->hasMany(AssetCategoryAccount::class, 'asset_category_id');
    }

    //--------------------------------------------------
    public function getNameAttribute(): string
    {
        return app()->getLocale() === 'ar' ? $this->name_ar : $this->name_en;
    }
}
