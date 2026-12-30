<?php

namespace Modules\Accounting\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Accounting\Enums\FixedAssetStatus;
use Modules\Accounting\Enums\RecognitionExecutionMode;
use Modules\Accounting\Traits\AccountingAuditable;
use Modules\Inventory\Models\PurchaseInvoiceItem;

class FixedAsset extends Model
{
    use HasFactory, SoftDeletes, AccountingAuditable;

    protected $table = 'accounting_fixed_assets';

    protected $fillable = [
        'entity_id',
        'asset_code',
        'name',
        'asset_category_id',
        'serial_number',
        'quantity',
        'cost_center_id',
        'asset_account_id',
        'accumulated_depreciation_account_id',
        'depreciation_expense_account_id',
        'journal_id',
        'acquisition_type',
        'payment_account_id',
        'acquisition_journal_entry_id',
        'purchase_invoice_item_id',
        'purchase_date',
        'depreciation_start_date',
        'purchase_cost',
        'salvage_value',
        'opening_accumulated_depreciation',
        'accumulated_depreciation',
        'useful_life_months',
        'execution_mode',
        'status',
        'disposal_date',
        'disposal_amount',
        'disposal_journal_entry_id',
        'disposal_notes',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'entity_id' => 'integer',
        'asset_category_id' => 'integer',
        'quantity' => 'decimal:3',
        'cost_center_id' => 'integer',
        'asset_account_id' => 'integer',
        'accumulated_depreciation_account_id' => 'integer',
        'depreciation_expense_account_id' => 'integer',
        'journal_id' => 'integer',
        'payment_account_id' => 'integer',
        'acquisition_journal_entry_id' => 'integer',
        'purchase_invoice_item_id' => 'integer',
        'purchase_date' => 'date',
        'depreciation_start_date' => 'date',
        'purchase_cost' => 'decimal:4',
        'salvage_value' => 'decimal:4',
        'opening_accumulated_depreciation' => 'decimal:4',
        'accumulated_depreciation' => 'decimal:4',
        'useful_life_months' => 'integer',
        'execution_mode' => RecognitionExecutionMode::class,
        'status' => FixedAssetStatus::class,
        'disposal_date' => 'date',
        'disposal_amount' => 'decimal:4',
        'disposal_journal_entry_id' => 'integer',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    //--------------------------------------------------
    // Relationships
    //--------------------------------------------------

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'entity_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    /** The invoice line that created this asset. */
    public function purchaseInvoiceItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoiceItem::class, 'purchase_invoice_item_id');
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class, 'cost_center_id');
    }

    public function assetAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'asset_account_id');
    }

    public function accumulatedDepreciationAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'accumulated_depreciation_account_id');
    }

    public function depreciationExpenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'depreciation_expense_account_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payment_account_id');
    }

    public function acquisitionJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'acquisition_journal_entry_id');
    }

    public function disposalJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'disposal_journal_entry_id');
    }

    public function depreciations(): HasMany
    {
        return $this->hasMany(FixedAssetDepreciation::class, 'fixed_asset_id')->orderBy('period_number');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    //--------------------------------------------------
    // Scopes & Computed Attributes
    //--------------------------------------------------

    public function scopeForEntity($query, int $entityId)
    {
        return $query->where('entity_id', $entityId);
    }

    public function isDraft(): bool
    {
        return $this->status === FixedAssetStatus::DRAFT;
    }

    public function getNetBookValueAttribute(): float
    {
        return round(max(0, (float) $this->purchase_cost - (float) $this->accumulated_depreciation), 4);
    }

    public function getDepreciableAmountAttribute(): float
    {
        return round(max(0, (float) $this->purchase_cost - (float) $this->salvage_value - (float) $this->opening_accumulated_depreciation), 4);
    }

    public function getMonthlyDepreciationAttribute(): float
    {
        $months = max(1, (int) $this->useful_life_months);
        return round($this->depreciable_amount / $months, 4);
    }
}
