<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\JournalEntry;

class PurchaseInvoice extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'inventory_purchase_invoices';

    /** Saved only: no entry, no stock and no assets yet, and it can still be changed or deleted. */
    public const STATUS_DRAFT = 'draft';
    public const STATUS_POSTED = 'posted';

    protected $fillable = [
        'entity_id',
        'supplier_id',
        'warehouse_id',
        'cost_center_id',
        'invoice_number',
        'status',
        'supplier_invoice_number',
        'invoice_date',
        'due_date',
        'payment_type',
        'credit_account_id',
        'subtotal',
        'discount_amount',
        'total_amount',
        'paid_amount',
        'payment_status',
        'journal_entry_id',
        'discount_journal_entry_id',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'entity_id' => 'integer',
        'supplier_id' => 'integer',
        'warehouse_id' => 'integer',
        'cost_center_id' => 'integer',
        'invoice_date' => 'date',
        'credit_account_id' => 'integer',
        'due_date' => 'date',
        'subtotal' => 'decimal:4',
        'discount_amount' => 'decimal:4',
        'total_amount' => 'decimal:4',
        'paid_amount' => 'decimal:4',
        'journal_entry_id' => 'integer',
        'discount_journal_entry_id' => 'integer',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'entity_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class, 'cost_center_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function discountJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'discount_journal_entry_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseInvoiceItem::class, 'purchase_invoice_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PurchasePayment::class, 'purchase_invoice_id')->latest('payment_date')->latest('id');
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), self::STATUS_POSTED);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function getRemainingAmountAttribute(): float
    {
        return round(max(0, (float) $this->total_amount - (float) $this->paid_amount), 4);
    }
}
