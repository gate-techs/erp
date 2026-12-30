<?php

namespace Modules\Inventory\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\JournalEntry;

class SalesInvoice extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_POSTED = 'posted';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'inventory_sales_invoices';

    protected $fillable = [
        'entity_id', 'invoice_number', 'status', 'invoice_date', 'customer_name', 'student_id', 'warehouse_id',
        'cost_center_id', 'total_amount', 'cost_amount', 'journal_entry_id', 'notes',
        'created_by', 'updated_by', 'posted_by', 'posted_at',
    ];

    protected $casts = [
        'entity_id' => 'integer',
        'invoice_date' => 'date',
        'student_id' => 'integer',
        'warehouse_id' => 'integer',
        'cost_center_id' => 'integer',
        'total_amount' => 'decimal:4',
        'cost_amount' => 'decimal:4',
        'journal_entry_id' => 'integer',
        'posted_at' => 'datetime',
    ];

    //------------------------------------------
    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_DRAFT => __('Draft'),
            self::STATUS_POSTED => __('Posted'),
            self::STATUS_CANCELLED => __('Cancelled'),
        ];
    }

    //------------------------------------------
    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    //------------------------------------------
    public function lines(): HasMany
    {
        return $this->hasMany(SalesInvoiceItem::class, 'sales_invoice_id');
    }

    //------------------------------------------
    public function receipts(): HasMany
    {
        return $this->hasMany(SalesReceipt::class, 'sales_invoice_id');
    }

    //------------------------------------------
    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'entity_id');
    }

    //------------------------------------------
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id')->withTrashed();
    }

    //------------------------------------------
    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class, 'cost_center_id');
    }

    //------------------------------------------
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    //------------------------------------------
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    //------------------------------------------
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
