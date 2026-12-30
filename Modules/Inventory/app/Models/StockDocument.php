<?php

namespace Modules\Inventory\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\JournalEntry;

/** Issue from a warehouse, transfer between two of them, or a count of one. */
class StockDocument extends Model
{
    public const TYPE_ISSUE = 'issue';
    public const TYPE_TRANSFER = 'transfer';
    public const TYPE_COUNT = 'count';
    public const TYPE_OPENING = 'opening';

    /** The types of each of the two screens. */
    public const MOVEMENTS = [self::TYPE_ISSUE, self::TYPE_TRANSFER];
    public const COUNTS = [self::TYPE_COUNT, self::TYPE_OPENING];

    /** Saved only: the stock and the books are not touched, and it can still be changed or deleted. */
    public const STATUS_DRAFT = 'draft';
    public const STATUS_POSTED = 'posted';

    protected $table = 'inventory_stock_documents';

    protected $fillable = [
        'entity_id', 'type', 'number', 'status', 'document_date', 'warehouse_id', 'to_warehouse_id', 'cost_center_id',
        'issue_reason_id', 'recipient', 'makes_entry', 'total_amount', 'journal_entry_id', 'notes',
        'created_by', 'updated_by', 'posted_by', 'posted_at',
    ];

    protected $casts = [
        'entity_id' => 'integer',
        'document_date' => 'date',
        'warehouse_id' => 'integer',
        'to_warehouse_id' => 'integer',
        'cost_center_id' => 'integer',
        'issue_reason_id' => 'integer',
        'makes_entry' => 'boolean',
        'total_amount' => 'decimal:4',
        'journal_entry_id' => 'integer',
        'created_by' => 'integer',
        'updated_by' => 'integer',
        'posted_by' => 'integer',
        'posted_at' => 'datetime',
    ];

    //------------------------------------------
    public static function typeLabels(): array
    {
        return [
            self::TYPE_ISSUE => __('Stock Issue'),
            self::TYPE_TRANSFER => __('Stock Transfer'),
            self::TYPE_COUNT => __('Stock Count'),
            self::TYPE_OPENING => __('Opening Count'),
        ];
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
    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id')->withTrashed();
    }

    //------------------------------------------
    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class, 'cost_center_id');
    }

    //------------------------------------------
    public function issueReason(): BelongsTo
    {
        return $this->belongsTo(IssueReason::class, 'issue_reason_id');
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

    //------------------------------------------
    public function lines(): HasMany
    {
        return $this->hasMany(StockDocumentLine::class, 'stock_document_id')->orderBy('id');
    }

    //------------------------------------------
    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    //------------------------------------------
    public function isCount(): bool
    {
        return in_array($this->type, self::COUNTS, true);
    }

    //------------------------------------------
    public function getTypeLabelAttribute(): string
    {
        return self::typeLabels()[$this->type] ?? $this->type;
    }
}
